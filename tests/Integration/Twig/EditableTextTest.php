<?php

namespace App\Tests\Integration\Twig;

use App\Entity\Address;
use App\Entity\DynamicContent;
use App\Entity\ShiftAlert;
use App\Entity\ShiftBucket;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\PersistsEntities;
use App\Twig\EditableText;
use App\Twig\EditableTextException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The texts written on the administration pages: what they can use, and what
 * their author reads when they use something else.
 *
 * @internal
 */
class EditableTextTest extends KernelTestCase
{
    use PersistsEntities;

    /** @var TestHandler */
    private $log;

    protected function setUp(): void
    {
        static::bootKernel();
        $this->log = new TestHandler();
    }

    /**
     * A cooperative starts its own text from the default one.
     *
     * @dataProvider defaultTemplates
     */
    public function testADefaultTemplateGivesTheSameTextOnceCopied(string $template): void
    {
        $twig = static::$container->get('twig');
        $membership = static::persist(MembershipBuilder::aMembership()->build());
        $bucket = new ShiftBucket();
        $bucket->addShift(ShiftBuilder::aShift()->startingAt(new \DateTime('2030-03-04 09:00'))->build());
        $variables = [
            'alerts' => [new ShiftAlert($bucket, 'Il manque 1 personne')],
            'date' => new \DateTime('2030-03-04'),
            'membership_late_alerts' => [$membership],
        ];

        $text = $this->editableText()->render($twig->getLoader()->getSourceContext($template)->getCode(), $variables);

        $this->assertSame($twig->render($template, $variables), $text);
        $this->assertGreaterThan(20, strlen(trim($text)), 'The text is not empty.');
    }

    /**
     * @return iterable<string, string[]>
     */
    public function defaultTemplates(): iterable
    {
        yield 'shift alerts, mail' => ['emails/shift_alerts_default.html.twig'];

        yield 'shift alerts, Mattermost' => ['markdown/shift_alerts_default.md.twig'];

        yield 'late members' => ['emails/shift_late_alerts_default.html.twig'];
    }

    /**
     * @dataProvider usualTexts
     */
    public function testAUsualTextIsRendered(string $text, string $expected): void
    {
        $membership = MembershipBuilder::aMembership()
            ->withMemberNumber(987001)
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Alice', 'Martin'))
            ->registeredOn(new \DateTime('2030-01-02'))
            ->build()
        ;
        static::persist($membership);

        $rendered = $this->editableText()->render($text, [
            'beneficiary' => $membership->getMainBeneficiary(),
            'remainingDays' => 12,
            'expirationDate' => new \DateTime('2030-03-04'),
        ]);

        $this->assertSame($expected, $rendered);
    }

    /**
     * @return iterable<string, string[]>
     */
    public function usualTexts(): iterable
    {
        yield 'plain text' => ['<p>Bonjour !</p>', '<p>Bonjour !</p>'];

        yield 'empty' => ['', ''];

        yield 'first name' => ['Bonjour {{ beneficiary.firstname }}', 'Bonjour Alice'];

        yield 'getter' => ['{{ beneficiary.getFirstname() }}', 'Alice'];

        yield 'member number' => ['n° {{ beneficiary.membership.memberNumber }}', 'n° 987001'];

        yield 'last registration' => ["{{ beneficiary.membership.lastRegistration.date|date('d/m/Y') }}", '02/01/2030'];

        yield 'filters of the application' => ['{{ expirationDate|date_short }} {{ 90|duration_from_minutes }}', '04/03/2030 1h30'];

        yield 'days and date' => ["{{ remainingDays }} jours, le {{ expirationDate|date('d/m') }}", '12 jours, le 04/03'];

        yield 'format of a date' => ["{{ expirationDate.format('Y') }}", '2030'];

        yield 'loop on a list' => ['{% for b in beneficiary.membership.beneficiaries %}{{ loop.index }}. {{ b.lastname|upper }}{% endfor %}', '1. MARTIN'];

        yield 'condition' => ['{% if beneficiary.membership.withdrawn %}parti{% elseif remainingDays is not empty %}là{% else %}?{% endif %}', 'là'];

        yield 'text of the members, escaped' => ["{% set nom = '<b>' ~ beneficiary.firstname %}{{ nom }}", '&lt;b&gt;Alice'];

        yield 'function of the application' => ["{{ path('homepage') }}", '/'];

        yield 'unknown member of the object' => ['{{ beneficiary.surnom|default("-") }}', '-'];

        yield 'filter applied to a block' => ['{% apply spaceless %}<p> </p> <b>x</b>{% endapply %}', '<p></p><b>x</b>'];

        yield 'spaceless value, still escaped' => ["{{ ('<b>' ~ beneficiary.firstname)|spaceless }}", '&lt;b&gt;Alice'];

        yield 'spaceless block, value inside escaped' => ["{% apply spaceless %}<p> {{ '<i>' ~ beneficiary.firstname }} </p> <br>{% endapply %}", '<p> &lt;i&gt;Alice </p><br>'];

        yield 'joined list' => ["{{ ['a', 'b', 'c']|join(', ', ' et ') }}", 'a, b et c'];

        yield 'joined collection' => ['{{ beneficiary.membership.beneficiaries|join(", ") }}', '#987001 Alice MARTIN'];
    }

    /**
     * A list that names a member wrongly would refuse it without a word here.
     */
    public function testTheListsNameWhatExists(): void
    {
        $lists = (new \ReflectionClass(EditableText::class))->getConstants();
        foreach ($lists['METHODS'] as $class => $methods) {
            foreach ($methods as $method) {
                $this->assertTrue(method_exists($class, $method), $class . '::' . $method);
            }
            // Twig reads a public property before looking for its getter: both are listed, or none.
            foreach (0 === strpos($class, 'App\\') ? (new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) : [] as $property) {
                $this->assertSame(
                    in_array('get' . ucfirst($property->getName()), $methods, true),
                    in_array($property->getName(), $lists['PROPERTIES'][$class] ?? [], true),
                    $class . '::$' . $property->getName()
                );
            }
        }

        $twig = static::$container->get('twig');
        foreach ($lists['GLOBALS'] as $name) {
            $this->assertArrayHasKey($name, $twig->getGlobals());
        }
        foreach (array_merge($lists['CORE_FILTERS'], $lists['APP_FILTERS']) as $name) {
            $this->assertNotFalse($twig->getFilter($name), $name);
        }
        foreach (array_merge($lists['CORE_FUNCTIONS'], $lists['APP_FUNCTIONS']) as $name) {
            $this->assertNotFalse($twig->getFunction($name), $name);
        }
    }

    public function testATextReadsTheSettingsOfTheCooperative(): void
    {
        $text = '{{ site_name }} {{ local_currency_name }}';

        $this->assertSame(
            static::$container->get('twig')->createTemplate($text)->render(),
            $this->editableText()->render($text, [])
        );
    }

    /**
     * @dataProvider unavailable
     */
    public function testWhatIsNotListedIsRefusedWithItsName(string $text, string $refusal): void
    {
        $this->assertSame($refusal, $this->editableText()->refusalOf($text), 'The author is told when saving.');

        $this->expectException(EditableTextException::class);
        $this->expectExceptionMessage($refusal);
        $this->editableText()->render($text, ['beneficiary' => MembershipBuilder::aMembership()->build()->getMainBeneficiary()]);
    }

    /**
     * @return iterable<string, string[]>
     */
    public function unavailable(): iterable
    {
        yield 'tag' => ["{% include 'layout.html.twig' %}", 'La balise « include » n\'est pas disponible dans ce texte.'];

        yield 'tag about the layout' => ["{% extends 'layout.html.twig' %}", 'La balise « extends » n\'est pas disponible dans ce texte.'];

        yield 'filter of Twig' => ['{{ [1]|json_encode }}', 'Le filtre « json_encode » n\'est pas disponible dans ce texte.'];

        yield 'filter of the application' => ["{{ '1'|barcode }}", 'Le filtre « barcode » n\'est pas disponible dans ce texte.'];

        yield 'function of Twig' => ["{{ source('layout.html.twig') }}", 'La fonction « source » n\'est pas disponible dans ce texte.'];

        yield 'function of the application' => ["{{ asset_version('a') }}", 'La fonction « asset_version » n\'est pas disponible dans ce texte.'];

        yield 'test' => ["{{ 1 is constant('PHP_VERSION') }}", 'Le test « constant » n\'est pas disponible dans ce texte.'];

        yield 'variable of the pages' => ['{{ app.user.roles|join }}', 'La variable « app » n\'est pas disponible dans ce texte.'];

        yield 'member of an object' => ['{{ beneficiary.user.roles|join }}', '« roles » n\'est pas disponible dans ce texte.'];

        yield 'syntax' => ["Bonjour\n{{ beneficiary.firstname", 'Ce texte contient une erreur d\'écriture à la ligne 2 : Unexpected token "end of template" ("end of print statement" expected).'];
    }

    /**
     * The members of the objects are checked again when they are read.
     */
    public function testANameBuiltByTheTextFollowsTheSameList(): void
    {
        $variables = ['beneficiary' => MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Alice', 'Martin'))->build()->getMainBeneficiary()];

        $this->assertSame('Alice', $this->editableText()->render("{{ attribute(beneficiary, 'first' ~ 'name') }}", $variables));

        $this->expectException(EditableTextException::class);
        $this->expectExceptionMessage('« roles » n\'est pas disponible dans ce texte.');
        $this->editableText()->render("{{ attribute(beneficiary.user, 'ro' ~ 'les')|join }}", $variables);
    }

    /**
     * The "join" of Twig casts an object that is not a list to an array, and
     * would print its private properties.
     */
    public function testJoinDoesNotOpenAnObject(): void
    {
        $address = new Address();
        $address->setStreet1('1 rue des Tests');
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->build();
        $beneficiary->setAddress($address);

        $this->expectException(EditableTextException::class);
        $this->expectExceptionMessage('le filtre « join » ne s\'applique qu\'à une liste');
        $this->editableText()->render('{{ beneficiary.address|join(", ") }}', ['beneficiary' => $beneficiary]);
    }

    /**
     * The shifts of a bucket are a collection built in memory, which has a
     * "__toString": the sandbox asks for it before applying a filter.
     */
    public function testAFilterAppliesToTheShiftsOfABucket(): void
    {
        $bucket = new ShiftBucket();
        $bucket->addShift(ShiftBuilder::aShift()->startingAt(new \DateTime('2030-03-04 09:00'))->build());

        $rendered = $this->editableText()->render(
            '{% for alert in alerts %}{{ alert.bucket.shifts|length }} {{ alert.bucket.sortedShifts|length }}{% endfor %}',
            ['alerts' => [new ShiftAlert($bucket, 'Il manque 1 personne')]]
        );

        $this->assertSame('1 1', $rendered);
    }

    public function testAFailureWhileRenderingIsExplainedToo(): void
    {
        $this->expectException(EditableTextException::class);
        $this->expectExceptionMessageMatches('/^Ce texte ne peut pas être affiché : /');
        $this->editableText()->render("{{ 'pas une date'|date('Y') }}", []);
    }

    public function testAContentThatCannotBeUsedGivesWayToTheDefaultTemplate(): void
    {
        $content = new DynamicContent();
        $content->setCode('SHIFT_ALERT_EMAIL');
        $content->setContent('{{ app.locale }}');

        $text = $this->editableText()->renderContent($content, 'emails/shift_alerts_default.html.twig', [
            'alerts' => [['bucket' => ['start' => new \DateTime('2030-03-04 09:00'), 'end' => new \DateTime('2030-03-04 12:00')], 'issue' => 'Il manque 1 personne']],
        ]);

        $this->assertStringContainsString('Il manque 1 personne', $text);
        $this->assertTrue($this->log->hasErrorThatContains('SHIFT_ALERT_EMAIL'), 'The administrator finds the reason in the log.');
        $this->assertTrue($this->log->hasErrorThatContains('La variable « app »'));
    }

    public function testAContentIsUsedInsteadOfTheDefaultTemplate(): void
    {
        $content = new DynamicContent();
        $content->setContent('{{ alerts|length }} alerte(s)');

        $this->assertSame('1 alerte(s)', $this->editableText()->renderContent($content, 'emails/shift_alerts_default.html.twig', ['alerts' => ['x']]));
        $this->assertSame([], $this->log->getRecords());
    }

    public function testWithoutContentNorDefaultTemplateThereIsNoText(): void
    {
        $this->assertSame('', $this->editableText()->renderContent(null, null, []));
    }

    private function editableText(): EditableText
    {
        return new EditableText(static::$container->get('twig'), new Logger('test', [$this->log]));
    }
}
