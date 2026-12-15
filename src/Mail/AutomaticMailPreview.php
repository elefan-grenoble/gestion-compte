<?php

namespace App\Mail;

use App\Entity\Beneficiary;
use App\Entity\Code;
use App\Entity\DynamicContent;
use App\Entity\Event;
use App\Entity\HelloassoPayment;
use App\Entity\Job;
use App\Entity\Membership;
use App\Entity\Proxy;
use App\Entity\Shift;
use App\Entity\ShiftAlert;
use App\Entity\ShiftBucket;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Environment;
use Twig\TemplateWrapper;

/**
 * Renders an automatic mail with made-up data (Camille Dupont, a shift next
 * week...) for the admin page "Mails automatiques": as written in the code,
 * or with a subject and a body written in the admin. The editable texts
 * (Contenus) are the real ones of the installation.
 *
 * Nothing is written: the sample entities are never persisted.
 */
class AutomaticMailPreview
{
    /** @var Environment */
    private $twig;

    /** @var AutomaticMailer */
    private $mailer;

    /** @var EntityManagerInterface */
    private $em;

    /** @var string */
    private $projectName;

    /** @var null|string */
    private $wikiKeysUrl;

    /** @var mixed */
    private $reserveDelay;

    /** @var string */
    private $locale;

    /**
     * @param mixed  $reserveDelay RESERVE_NEW_SHIFT_TO_PRIOR_SHIFTER_DELAY
     * @param string $locale       the locale of the dates in the mails (as EmailingEventListener)
     */
    public function __construct(Environment $twig, AutomaticMailer $mailer, EntityManagerInterface $em, string $projectName, ?string $wikiKeysUrl, $reserveDelay, string $locale)
    {
        $this->locale = $locale;
        $this->twig = $twig;
        $this->mailer = $mailer;
        $this->em = $em;
        $this->projectName = $projectName;
        $this->wikiKeysUrl = $wikiKeysUrl;
        $this->reserveDelay = $reserveDelay;
    }

    /**
     * The body of the mail, as HTML.
     *
     * @param null|string $body a body written in the admin (Twig), instead of the default one;
     *                          throws if it does not render
     */
    public function render(AutomaticMail $mail, ?string $body = null): string
    {
        $context = $this->context($mail);

        if (null !== $body) {
            return $this->mailer->renderString($body, $context);
        }

        return $this->twig->render($this->defaultBody($mail), $context);
    }

    /**
     * The subject: the one written in the admin, rendered with the sample
     * data (throws if it does not render), or the description of the
     * subject of the code, with its variable parts between « ».
     */
    public function subject(AutomaticMail $mail, ?string $subject): string
    {
        if (null === $subject) {
            return $mail->getSubject();
        }

        return $this->mailer->renderSubjectTemplate($subject, $this->context($mail));
    }

    /**
     * The body sent when the admin did not rewrite it: the template of the
     * catalog, or for the team alerts their editable text, when it exists
     * (as the sending code does).
     *
     * @return string|TemplateWrapper
     */
    public function defaultBody(AutomaticMail $mail)
    {
        if (null !== $source = $this->alertDynamicContent($mail)) {
            return $this->twig->createTemplate($source);
        }

        return $mail->getTemplate();
    }

    /**
     * The Twig code of the default body, to start from in the admin.
     */
    public function defaultBodySource(AutomaticMail $mail): string
    {
        return $this->alertDynamicContent($mail) ?? $this->twig->getLoader()->getSourceContext($mail->getTemplate())->getCode();
    }

    /**
     * The sample variables of the mail (Camille Dupont, a shift next tuesday...).
     *
     * @return array<string, mixed>
     */
    public function context(AutomaticMail $mail): array
    {
        // The dates of the mails are written with strftime(), in the language of the sending code.
        setlocale(LC_TIME, $this->locale);

        return $this->sampleContext($mail);
    }

    /**
     * The editable text (Contenus) of a team alert, when the coop wrote one.
     */
    private function alertDynamicContent(AutomaticMail $mail): ?string
    {
        if (!in_array($mail->getCode(), ['shift-alerts', 'shift-late-alerts'], true) || !$this->dynamicContentExists($mail->getDynamicContent())) {
            return null;
        }

        return $this->dynamicContent($mail->getDynamicContent());
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleContext(AutomaticMail $mail): array
    {
        $member = $this->beneficiary('Camille', 'Dupont', 'camille.dupont@example.org', 1234);
        $other = $this->beneficiary('Dominique', 'Martin', 'dominique.martin@example.org', 1235);
        $shift = $this->shift($member, new \DateTime('next tuesday 9:30'));
        $payment = (new HelloassoPayment())->setAmount(20);
        $url = 'https://example.org/…';

        switch ($mail->getCode()) {
            case 'welcome':
                return ['user' => $member->getUser(), 'dynamicContent' => $this->dynamicContent('WELCOME_EMAIL'), 'login_url' => $url];

            case 'password-reset':
                return ['user' => $member->getUser(), 'confirmationUrl' => $url];

            case 'beneficiary-added':
                return ['owner' => $member, 'beneficiary' => $other];

            case 'pre-membership-invite':
                return ['register_url' => $url, 'dynamicContent' => $this->dynamicContent('PRE_MEMBERSHIP_EMAIL')];

            case 'pre-membership-recall':
                return ['register_url' => $url, 'dynamicContent' => $this->dynamicContent('PRE_MEMBERSHIP_EMAIL'), 'rdate' => new \DateTime('-10 days')];

            case 'registration-helloasso':
            case 'reregistration-helloasso':
                return ['beneficiary' => $member, 'payment' => $payment];

            case 'reregistration-too-early':
                return ['beneficiary' => $member, 'payment' => $payment, 'membershipExpiration' => new \DateTime('+3 months')];

            case 'helloasso-unknown-payer':
                return ['firstname' => 'Camille', 'email' => 'camille.dupont@example.org', 'project_name' => $this->projectName, 'url' => $url];

            case 'shift-booked':
                return ['shift' => $shift, 'home_url' => $url];

            case 'shift-booked-copy':
                return ['shift' => $shift->setBookedTime(new \DateTime())];

            case 'shift-reminder':
                $text = $this->twig->createTemplate($this->dynamicContent('SHIFT_REMINDER_EMAIL'));

                return ['shift' => $shift, 'dynamicContent' => $this->twig->render($text, ['beneficiary' => $member]), 'home_url' => $url];

            case 'shift-freed':
            case 'shift-deleted':
                return ['shift' => $shift, 'beneficiary' => $member];

            case 'shift-reserved-back':
                $shift->setLastShifter($member);

                return [
                    'shift' => $shift,
                    'oldshift' => $this->shift($member, new \DateTime('-4 weeks tuesday 9:30')),
                    'days' => 7,
                    'reserve_new_shift_to_prior_shifter_delay' => $this->reserveDelay,
                    'accept_url' => $url,
                    'reject_url' => $url,
                ];

            case 'coshifter-message':
                // The shift is the one of the member who writes, as in ShiftController::contactFormAction().
                return ['message' => "Bonjour !\nJe pourrai arriver dix minutes en retard mardi, désolé·e.", 'from' => $other, 'firstnames' => ['Camille'], 'shift' => $this->shift($other, new \DateTime('next tuesday 9:30'))];

            case 'beneficiary-no-longer-new':
                return ['beneficiary' => $member, 'home_url' => $url];

            case 'cycle-start':
                return ['beneficiary' => $member, 'home_url' => $url];

            case 'cycle-half':
                return ['membership' => $member->getMembership(), 'home_url' => $url];

            case 'code-new':
                return [
                    'code' => $this->code($member, '4821'),
                    'codes' => [$this->code($member, '1379')],
                    'changeCodeUrl' => $url,
                    'wiki_keys_url' => $this->wikiKeysUrl,
                ];

            case 'code-change-check':
                return ['code' => $this->code($member, '4821'), 'changeCodeUrl' => $url];

            case 'proxy-owner':
            case 'proxy-giver':
                $event = (new Event())->setTitle('Assemblée générale')->setDate(new \DateTime('next saturday 14:00'));
                $proxy = (new Proxy())->setEvent($event)->setOwner($member)->setGiver($other->getMembership());

                return ['proxy' => $proxy, 'ownerBeneficiary' => $member, 'giverMainBeneficiary' => $other];

            case 'shift-alerts':
                $bucket = new ShiftBucket();
                $bucket->addShift($shift);

                return ['alerts' => [new ShiftAlert($bucket, '1 personne sur 3')], 'date' => $shift->getStart()];

            case 'shift-late-alerts':
                return ['membership_late_alerts' => [
                    ['beneficiaries' => [$member], 'shiftTimeCount' => -180],
                    ['beneficiaries' => [$other], 'shiftTimeCount' => -90],
                ]];
        }

        throw new \LogicException(sprintf('No sample data for the automatic mail "%s".', $mail->getCode()));
    }

    private function beneficiary(string $firstname, string $lastname, string $email, int $memberNumber): Beneficiary
    {
        $user = new User();
        $user->setUsername(strtolower($firstname));
        $user->setEmail($email);
        $user->setLastLogin(new \DateTime('-1 month'));

        $beneficiary = new Beneficiary();
        $beneficiary->setFirstname($firstname);
        $beneficiary->setLastname($lastname);
        $beneficiary->setUser($user);
        $user->setBeneficiary($beneficiary);

        $membership = new Membership();
        $membership->setMemberNumber($memberNumber);
        $membership->addBeneficiary($beneficiary);
        $membership->setMainBeneficiary($beneficiary);
        $beneficiary->setMembership($membership);

        // An id that matches nothing: the Twig filters that query the database find nothing.
        $this->setId($beneficiary, 0);

        return $beneficiary;
    }

    private function shift(Beneficiary $shifter, \DateTime $start): Shift
    {
        $job = new Job();
        $job->setName('Caisse');

        $shift = new Shift();
        $shift->setStart($start);
        $shift->setEnd((clone $start)->modify('+3 hours'));
        $shift->setJob($job);
        $shift->setShifter($shifter);

        return $shift;
    }

    private function code(Beneficiary $registrar, string $value): Code
    {
        $code = new Code();
        $code->setValue($value);
        $code->setRegistrar($registrar->getUser());
        $code->setCreatedAt(new \DateTime('today 18:42'));

        return $code;
    }

    private function dynamicContentExists(?string $code): bool
    {
        return null !== $code && null !== $this->em->getRepository(DynamicContent::class)->findOneBy(['code' => $code]);
    }

    private function dynamicContent(?string $code): string
    {
        $content = null === $code ? null : $this->em->getRepository(DynamicContent::class)->findOneBy(['code' => $code]);

        return $content ? (string) $content->getContent() : '';
    }

    private function setId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setAccessible(true);
        $property->setValue($entity, $id);
    }
}
