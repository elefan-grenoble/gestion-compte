<?php

namespace App\Twig;

use App\Entity\AbstractRegistration;
use App\Entity\Address;
use App\Entity\Beneficiary;
use App\Entity\Commission;
use App\Entity\DynamicContent;
use App\Entity\Formation;
use App\Entity\Job;
use App\Entity\Membership;
use App\Entity\Period;
use App\Entity\PeriodPosition;
use App\Entity\Registration;
use App\Entity\Shift;
use App\Entity\ShiftAlert;
use App\Entity\ShiftBucket;
use App\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Psr\Log\LoggerInterface;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\AssignNameExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\Expression\TestExpression;
use Twig\Node\Node;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedPropertyError;
use Twig\Sandbox\SecurityPolicy;
use Twig\Source;
use Twig\Template;
use Twig\TemplateWrapper;
use Twig\Token;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Renders the texts written on the administration pages (dynamic contents,
 * email templates, mails to the members).
 *
 * They are written in Twig, but only with what is listed here. To offer more to
 * these texts, add it to the lists: read-only members, nothing that gives
 * access to an account, to a badge or to the notes about a member.
 */
class EditableText
{
    /** An "end" tag goes with its opening tag. */
    private const TAGS = ['apply', 'else', 'elseif', 'for', 'if', 'set', 'spaceless'];

    /** Filters of Twig. */
    private const CORE_FILTERS = [
        'abs', 'batch', 'capitalize', 'date', 'date_modify', 'default', 'e', 'escape', 'filter', 'first', 'format',
        'join', 'keys', 'last', 'length', 'lower', 'map', 'merge', 'nl2br', 'number_format', 'raw', 'reduce', 'replace',
        'reverse', 'round', 'slice', 'sort', 'spaceless', 'split', 'striptags', 'title', 'trim', 'upper', 'url_encode',
    ];

    /** Filters of the application. */
    private const APP_FILTERS = [
        'can_register', 'date_fr', 'date_fr_full', 'date_fr_full_with_time', 'date_fr_long', 'date_fr_long_with_time',
        'date_fr_with_time', 'date_short', 'date_time', 'date_w3c', 'duration_from_minutes', 'ellipsis', 'expire',
        'markdown', 'payment_mode', 'payment_mode_devise', 'print_with_number_and_status_icon', 'remainder',
        'time_short', 'to_phone_groups', 'uptodate',
    ];

    /** Functions of Twig. */
    private const CORE_FUNCTIONS = ['cycle', 'date', 'max', 'min', 'random', 'range'];

    /** Functions of the application. */
    private const APP_FUNCTIONS = ['absolute_url', 'asset', 'path', 'url', 'week_cycle_index', 'week_cycle_letter'];

    private const TESTS = ['defined', 'divisible by', 'empty', 'even', 'iterable', 'none', 'null', 'odd', 'same as'];

    /** Variables of every template (config/packages/twig.yaml). */
    private const GLOBALS = [
        'cycle_type', 'due_duration_by_cycle', 'helloasso_registration_campaign_url', 'local_currency_name',
        'main_color', 'maximum_nb_of_beneficiaries_in_membership', 'project_name', 'project_url',
        'project_url_display', 'registration_duration', 'site_name', 'support_email',
        'time_after_which_members_are_late_with_shifts', 'use_fly_and_fixed',
    ];

    private const METHODS = [
        Beneficiary::class => [
            '__toString', 'getAddress', 'getCommissions', 'getCreatedAt', 'getDisplayName',
            'getDisplayNameWithMemberNumber', 'getEmail', 'getFirstname', 'getFormations', 'getId', 'getLastname',
            'getMemberNumber', 'getMembership', 'getOwnedCommissions', 'getPeriodPositions', 'getPhone',
            'getPublicDisplayName', 'getPublicDisplayNameWithMemberNumber', 'getReservedShifts', 'getShifts',
            'getUser', 'isFlying', 'isMain', 'isNew',
        ],
        Membership::class => [
            '__toString', 'getBeneficiaries', 'getBeneficiariesWithMainInFirstPosition', 'getCommissions',
            'getCreatedAt', 'getDisplayMemberNumber', 'getFirstShiftDate', 'getFrozen', 'getFrozenChange', 'getId',
            'getLastRegistration', 'getMainBeneficiary', 'getMemberNumber', 'getMemberNumberWithBeneficiaryListString',
            'getOwnedCommissions', 'getRegistrations', 'getReservedShifts', 'getSavingTimeCount', 'getShiftTimeCount',
            'getWithdrawn', 'getWithdrawnDate', 'hasValidRegistrationBefore', 'isCurrentlyExemptedFromShifts',
            'isFlying', 'isFrozen', 'isWithdrawn',
        ],
        User::class => [
            '__toString', 'getBeneficiary', 'getEmail', 'getFirstname', 'getId', 'getLastname', 'getMembership',
            'getUsername', 'isEnabled',
        ],
        Address::class => ['getCity', 'getStreet1', 'getStreet2', 'getZipcode', 'isBlank'],
        AbstractRegistration::class => ['getAmount', 'getDate', 'getMode', 'getStartDate', 'getType'],
        Registration::class => ['getAmount', 'getCreatedAt', 'getDate', 'getMode'],
        Shift::class => [
            '__toString', 'getBookedTime', 'getDisplayDateFullWithTime', 'getDisplayDateLongWithTime',
            'getDisplayDateSeperateTime', 'getDisplayDateWithTime', 'getDuration', 'getEnd', 'getFormation', 'getId',
            'getIntervalCode', 'getIsCurrent', 'getIsFuture', 'getIsPast', 'getIsPastOrCurrent', 'getIsUpcoming',
            'getJob', 'getShifter', 'getStart', 'getWasCarriedOut', 'isFixe',
        ],
        ShiftAlert::class => ['getBucket', 'getIssue'],
        ShiftBucket::class => [
            'getDisplayDateLongWithTime', 'getDuration', 'getEnd', 'getFirst', 'getId', 'getIntervalCode', 'getJob',
            'getShifterCount', 'getShifts', 'getSortedShifts', 'getStart',
        ],
        Job::class => ['__toString', 'getColor', 'getDescription', 'getId', 'getMinShifterAlert', 'getName', 'getUrl', 'isEnabled'],
        Formation::class => ['__toString', 'getDescription', 'getId', 'getName', 'getUrl'],
        Commission::class => [
            '__toString', 'getDescription', 'getEmail', 'getId', 'getName', 'getNextMeetingDate', 'getNextMeetingDesc',
            'getOwners',
        ],
        Period::class => ['__toString', 'getDayOfWeek', 'getDayOfWeekString', 'getEnd', 'getId', 'getJob', 'getStart'],
        PeriodPosition::class => ['__toString', 'getFormation', 'getId', 'getPeriod', 'getShifter', 'getWeekCycle'],
        Collection::class => ['count', 'first', 'isEmpty', 'last'],
        // A collection built in memory has a "__toString" (class and hash), which
        // the sandbox asks for before applying a filter to it.
        ArrayCollection::class => ['__toString'],
        \DateTimeInterface::class => ['format', 'getTimestamp'],
        \DateInterval::class => ['format'],
    ];

    /** Public properties: Twig reads them before looking for a method. */
    private const PROPERTIES = [
        ShiftAlert::class => ['bucket', 'issue'],
        ShiftBucket::class => ['shifts'],
        \DateInterval::class => ['d', 'days', 'h', 'i', 'invert', 'm', 's', 'y'],
    ];

    /** @var Environment */
    private $twig;

    /** @var LoggerInterface */
    private $logger;

    /** @var null|Environment */
    private $environment;

    /** @var string[] variables of the application that the texts cannot read */
    private $withheldVariables = [];

    /** @var array<string, TemplateWrapper> */
    private $templates = [];

    public function __construct(Environment $twig, LoggerInterface $logger)
    {
        $this->twig = $twig;
        $this->logger = $logger;
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @throws EditableTextException when the text uses something else than the lists, or is not valid
     */
    public function render(string $text, array $variables): string
    {
        $template = $this->load($text);

        try {
            return $template->render($variables);
        } catch (\Throwable $e) {
            throw $this->explain($e);
        }
    }

    /**
     * Why the text cannot be used, null when it can.
     */
    public function refusalOf(?string $text): ?string
    {
        try {
            $this->load((string) $text);
        } catch (EditableTextException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * For the mails sent without anybody in front of the screen: a missing
     * content, or one that cannot be used, gives way to the default template
     * (to nothing without a default template), and the reason goes to the log.
     *
     * @param array<string, mixed> $variables
     */
    public function renderContent(?DynamicContent $content, ?string $defaultTemplate, array $variables): string
    {
        if ($content) {
            try {
                return $this->render((string) $content->getContent(), $variables);
            } catch (EditableTextException $e) {
                $this->logger->error(sprintf('The dynamic content "%s" was not used: %s', $content->getCode(), $e->getMessage()), ['exception' => $e]);
            }
        }

        return $defaultTemplate ? $this->twig->render($defaultTemplate, $variables) : '';
    }

    private function load(string $text): TemplateWrapper
    {
        if (!isset($this->templates[$text])) {
            try {
                $environment = $this->environment();
                // Before the text is compiled: the sandbox of Twig only checks a compiled template.
                $this->checkTags($environment, $text);
                $this->checkNode($environment->parse($environment->tokenize(new Source($text, 'text'))));
                $this->templates[$text] = $environment->createTemplate($text);
            } catch (\Throwable $e) {
                throw $this->explain($e);
            }
        }

        return $this->templates[$text];
    }

    /**
     * A Twig environment apart from the one of the pages: no template file, no
     * service, and only the listed filters and functions of the application.
     */
    private function environment(): Environment
    {
        if (null === $this->environment) {
            $environment = new Environment(new ArrayLoader(), [
                'autoescape' => 'html',
                'strict_variables' => $this->twig->isStrictVariables(),
            ]);
            $environment->addExtension(new SandboxExtension(new SecurityPolicy(
                self::TAGS,
                array_merge(self::CORE_FILTERS, self::APP_FILTERS),
                self::METHODS,
                self::PROPERTIES,
                array_merge(self::CORE_FUNCTIONS, self::APP_FUNCTIONS)
            ), true));
            $environment->addFilter($this->joinOfLists());
            // The "spaceless" of Twig 2 marks its result as safe without escaping
            // what it receives: "{{ name|spaceless }}" would print the HTML of a name.
            $environment->addFilter(new TwigFilter('spaceless', 'twig_spaceless', ['pre_escape' => 'html', 'is_safe' => ['html']]));
            foreach (self::APP_FILTERS as $name) {
                if ($filter = $this->twig->getFilter($name)) {
                    $environment->addFilter(new TwigFilter($name, $this->detached($filter->getCallable())));
                }
            }
            foreach (self::APP_FUNCTIONS as $name) {
                if ($function = $this->twig->getFunction($name)) {
                    $environment->addFunction(new TwigFunction($name, $this->detached($function->getCallable())));
                }
            }
            foreach ($this->twig->getGlobals() as $name => $value) {
                if (in_array($name, self::GLOBALS, true)) {
                    $environment->addGlobal($name, $value);
                } else {
                    $this->withheldVariables[] = $name;
                }
            }
            $this->environment = $environment;
        }

        return $this->environment;
    }

    /**
     * The "join" of Twig casts an object that is not a list to an array, and so
     * reads its private properties, whatever the lists say. It takes lists only
     * here.
     */
    private function joinOfLists(): TwigFilter
    {
        return new TwigFilter('join', static function ($value, $glue = '', $and = null) {
            if (is_object($value) && !$value instanceof \Traversable) {
                throw new RuntimeError('le filtre « join » ne s\'applique qu\'à une liste.');
            }

            return \twig_join_filter($value, $glue, $and);
        });
    }

    /**
     * Twig calls the method of an extension through the extension, which this
     * environment does not have.
     *
     * @param mixed $callable
     */
    private function detached($callable): \Closure
    {
        return static function (...$arguments) use ($callable) {
            return $callable(...$arguments);
        };
    }

    private function checkTags(Environment $environment, string $text): void
    {
        $stream = $environment->tokenize(new Source($text, 'text'));
        while (!$stream->isEOF()) {
            if (!$stream->next()->test(Token::BLOCK_START_TYPE) || !$stream->test(Token::NAME_TYPE)) {
                continue;
            }
            $tag = $stream->getCurrent()->getValue();
            if (!in_array(preg_replace('/^end/', '', $tag), self::TAGS, true)) {
                throw new EditableTextException(sprintf('La balise « %s » n\'est pas disponible dans ce texte.', $tag));
            }
        }
    }

    /**
     * What the sandbox does not check, or only once it reaches it: said when the
     * text is saved rather than when a mail leaves.
     */
    private function checkNode(Node $node): void
    {
        // The children first: in "a.b.c", "a" is the one to name.
        foreach ($node as $child) {
            $this->checkNode($child);
        }
        if ($node instanceof TestExpression && !in_array($node->getAttribute('name'), self::TESTS, true)) {
            throw new EditableTextException(sprintf('Le test « %s » n\'est pas disponible dans ce texte.', $node->getAttribute('name')));
        }
        if ($node instanceof NameExpression && !$node instanceof AssignNameExpression && in_array($node->getAttribute('name'), $this->withheldVariables, true)) {
            throw new EditableTextException(sprintf('La variable « %s » n\'est pas disponible dans ce texte.', $node->getAttribute('name')));
        }
        // "attribute(a, 'b')" is parsed as "a.b": the same rule applies to both.
        if ($node instanceof GetAttrExpression && Template::ARRAY_CALL !== $node->getAttribute('type')) {
            $attribute = $node->getNode('attribute');
            if ($attribute instanceof ConstantExpression && $this->isWithheld((string) $attribute->getAttribute('value'))) {
                throw $this->withheldMember((string) $attribute->getAttribute('value'));
            }
        }
    }

    /**
     * Whether the name is a member of the listed classes, in none of the lists.
     */
    private function isWithheld(string $name): bool
    {
        $exists = false;
        foreach (self::METHODS as $class => $methods) {
            foreach (['', 'get', 'is', 'has'] as $prefix) {
                if (in_array(strtolower($prefix . $name), array_map('strtolower', $methods), true)) {
                    return false;
                }
                $exists = $exists || method_exists($class, $prefix . $name);
            }
        }

        return $exists;
    }

    private function withheldMember(string $name): EditableTextException
    {
        return new EditableTextException(sprintf('« %s » n\'est pas disponible dans ce texte.', $name));
    }

    private function explain(\Throwable $e): EditableTextException
    {
        if ($e instanceof EditableTextException) {
            return $e;
        }
        if ($e instanceof SecurityNotAllowedMethodError) {
            return $this->withheldMember((string) preg_replace('/^(get|is|has)(?=.)/i', '', $e->getMethodName()));
        }
        if ($e instanceof SecurityNotAllowedPropertyError) {
            return $this->withheldMember($e->getPropertyName());
        }
        if ($e instanceof SecurityNotAllowedFilterError) {
            return new EditableTextException(sprintf('Le filtre « %s » n\'est pas disponible dans ce texte.', $e->getFilterName()));
        }
        if ($e instanceof SecurityNotAllowedFunctionError) {
            return new EditableTextException(sprintf('La fonction « %s » n\'est pas disponible dans ce texte.', $e->getFunctionName()));
        }
        if ($e instanceof SyntaxError) {
            // The filters and functions of the application that are not listed do not exist here.
            if (preg_match('/^Unknown "([^"]+)" (filter|function)/', $e->getRawMessage(), $matches)) {
                return new EditableTextException(sprintf(
                    'filter' === $matches[2] ? 'Le filtre « %s » n\'est pas disponible dans ce texte.' : 'La fonction « %s » n\'est pas disponible dans ce texte.',
                    $matches[1]
                ));
            }

            return new EditableTextException(sprintf('Ce texte contient une erreur d\'écriture à la ligne %d : %s', $e->getTemplateLine(), $e->getRawMessage()));
        }

        return new EditableTextException(sprintf('Ce texte ne peut pas être affiché : %s', $e instanceof TwigError ? $e->getRawMessage() : $e->getMessage()), 0, $e);
    }
}
