<?php

namespace App\EventListener;

use App\Helper\FrenchDate;
use App\Event\AnonymousBeneficiaryCreatedEvent;
use App\Event\AnonymousBeneficiaryRecallEvent;
use App\Event\BeneficiaryAddEvent;
use App\Event\CodeNewEvent;
use App\Event\EventProxyCreatedEvent;
use App\Event\HelloassoEvent;
use App\Event\MemberCreatedEvent;
use App\Event\MemberCycleHalfEvent;
use App\Event\MemberCycleStartEvent;
use App\Event\ShiftAlertsEvent;
use App\Event\ShiftReservedEvent;
use App\Event\ShiftBookedEvent;
use App\Event\ShiftFreedEvent;
use App\Event\ShiftReminderEvent;
use App\Event\ShiftDeletedEvent;
use App\Helper\SwipeCard;
use App\Mail\AutomaticMailer;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Logger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use App\Entity\DynamicContent;

class EmailingEventListener
{
    protected $em;
    protected $logger;
    protected $container;
    protected $due_duration_by_cycle;
    protected $member_email;
    protected $shift_email;
    protected $wiki_keys_url;
    protected $reserve_new_shift_to_prior_shifter_delay;
    private SwipeCard $swipeCardHelper;

    /** @var AutomaticMailer */
    private $automaticMailer;

    /** @var bool */
    protected $sendEmailCopyToAdminForBookedShift;

    public function __construct(EntityManagerInterface $entityManager, Logger $logger, Container $container, AutomaticMailer $automaticMailer, bool $sendEmailCopyToAdminForBookedShift, SwipeCard $swipeCardHelper)
    {
        $this->automaticMailer = $automaticMailer;
        $this->swipeCardHelper = $swipeCardHelper;
        $this->em = $entityManager;
        $this->logger = $logger;
        $this->container = $container;
        $this->due_duration_by_cycle = $this->container->getParameter('due_duration_by_cycle');
        $this->member_email = $this->container->getParameter('emails.member');
        $this->shift_email = $this->container->getParameter('emails.shift');
        $this->wiki_keys_url = $this->container->getParameter('wiki_keys_url');
        $this->reserve_new_shift_to_prior_shifter_delay = $this->container->getParameter('reserve_new_shift_to_prior_shifter_delay');
        $this->sendEmailCopyToAdminForBookedShift = $sendEmailCopyToAdminForBookedShift;
        $locale = $this->container->getParameter('locale');
        setlocale(LC_TIME, $locale);
    }

    /**
     * @throws \Exception
     */
    public function onAnonymousBeneficiaryCreated(AnonymousBeneficiaryCreatedEvent $event)
    {
        $this->logger->info('Emailing Listener: onAnonymousBeneficiaryCreated');

        $emailObject = 'Bienvenue à ' . $this->container->getParameter('project_name') . ', tu te présentes ?';
        $emailTo = $event->getAnonymousBeneficiary()->getEmail();

        $dynamicContent = $this->em->getRepository(DynamicContent::class)->findOneByCode('PRE_MEMBERSHIP_EMAIL');
        $dynamicContent = $dynamicContent ? $dynamicContent->getContent() : ''; // the coop may have deleted it

        $router = $this->container->get('router');
        if (!$event->getAnonymousBeneficiary()->getJoinTo()) {
            $url = $router->generate('member_new', ['code' => $this->swipeCardHelper->vigenereEncode($emailTo)], UrlGeneratorInterface::ABSOLUTE_URL);
        } else {
            $url = $router->generate('member_add_beneficiary', ['code' => $this->swipeCardHelper->vigenereEncode($emailTo)], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
            ->to($emailTo)
        ;

        $this->automaticMailer->send('pre-membership-invite', $email, [
            'register_url' => $url,
            'dynamicContent' => $dynamicContent,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onAnonymousBeneficiaryRecall(AnonymousBeneficiaryRecallEvent $event)
    {
        $this->logger->info('Emailing Listener: onAnonymousBeneficiaryRecall');

        $emailObject = 'Bienvenue à ' . $this->container->getParameter('project_name') . ', souhaites-tu te présenter ?';
        $emailTo = $event->getAnonymousBeneficiary()->getEmail();

        $dynamicContent = $this->em->getRepository(DynamicContent::class)->findOneByCode('PRE_MEMBERSHIP_EMAIL');
        $dynamicContent = $dynamicContent ? $dynamicContent->getContent() : ''; // the coop may have deleted it

        $router = $this->container->get('router');
        if (!$event->getAnonymousBeneficiary()->getJoinTo()) {
            $url = $router->generate('member_new', ['code' => $this->swipeCardHelper->vigenereEncode($emailTo)], UrlGeneratorInterface::ABSOLUTE_URL);
        } else {
            $url = $router->generate('member_add_beneficiary', ['code' => $this->swipeCardHelper->vigenereEncode($emailTo)], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
            ->to($emailTo)
        ;

        $this->automaticMailer->send('pre-membership-recall', $email, [
            'register_url' => $url,
            'dynamicContent' => $dynamicContent,
            'rdate' => $event->getAnonymousBeneficiary()->getCreatedAt(),
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onBeneficiaryAdd(BeneficiaryAddEvent $event)
    {
        $this->logger->info('Emailing Listener: onBeneficiaryAdd');

        $beneficiary = $event->getBeneficiary();
        $owner = $beneficiary->getMembership()->getMainBeneficiary();

        $emailObject = $beneficiary->getFirstname() . ' a été ajouté à ton compte ' . $this->container->getParameter('project_name');
        $emailTo = $owner->getEmail();

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
            ->to($emailTo)
        ;

        $this->automaticMailer->send('beneficiary-added', $email, [
            'owner' => $owner,
            'beneficiary' => $beneficiary,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onMemberCreated(MemberCreatedEvent $event)
    {
        $this->logger->info('Emailing Listener: onMemberCreated');

        // TODO ?
    }

    /**
     * @throws \Exception
     */
    public function onHelloassoRegistrationSuccess(HelloassoEvent $event)
    {
        $user = $event->getUser();
        $payment = $event->getPayment();

        $emailTo = $user->getEmail();

        if ($user->getBeneficiary()->getMembership()->getRegistrations()->count() > 1) {
            $code = 'reregistration-helloasso';
            $email = (new Email())
                ->subject('[ESPACE MEMBRES] Re-adhésion helloasso bien reçue !')
                ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
                ->to($emailTo)
            ;
        } else {
            $code = 'registration-helloasso';
            $email = (new Email())
                ->subject('[ESPACE MEMBRES] Adhésion helloasso bien reçue !')
                ->from(new Address($this->container->getParameter('transactional_mailer_user')))
                ->to($emailTo)
            ;
        }

        $this->automaticMailer->send($code, $email, [
            'beneficiary' => $user->getBeneficiary(),
            'payment' => $payment,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onHelloassoTooEarly(HelloassoEvent $event)
    {
        $user = $event->getUser();
        $payment = $event->getPayment();

        $membershipService = $this->container->get('membership_service');
        $membership = $user->getBeneficiary()->getMembership();
        $membershipExpiration = $membershipService->getExpire($membership);

        $emailObject = '[ESPACE MEMBRES] Oups ! il et trop tôt pour ré-adhérer !';
        $emailTo = $user->getEmail();

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
            ->to($emailTo)
        ;

        $this->automaticMailer->send('reregistration-too-early', $email, [
            'beneficiary' => $user->getBeneficiary(),
            'payment' => $payment,
            'membershipExpiration' => $membershipExpiration,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onShiftReserved(ShiftReservedEvent $event)
    {
        $this->logger->info('Emailing Listener: onShiftReserved');

        $shift = $event->getShift();
        $formerShift = $event->getFormerShift();
        $beneficiary = $shift->getLastShifter();

        $d = date_diff(new \DateTime('now'), $shift->getStart())->format('%a');

        $emailObject = '[ESPACE MEMBRES] Reprends ton créneau du ' . FrenchDate::format($formerShift->getStart(), 'd MMMM') . ' dans ' . $d . ' jours';
        $emailTo = $beneficiary->getEmail();

        $router = $this->container->get('router');
        $accept_url = $router->generate('shift_accept_reserved', ['id' => $shift->getId(), 'token' => $shift->getTmpToken($beneficiary->getId())], UrlGeneratorInterface::ABSOLUTE_URL);
        $reject_url = $router->generate('shift_reject_reserved', ['id' => $shift->getId(), 'token' => $shift->getTmpToken($beneficiary->getId())], UrlGeneratorInterface::ABSOLUTE_URL);

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
            ->to($emailTo)
        ;

        $this->automaticMailer->send('shift-reserved-back', $email, [
            'shift' => $shift,
            'oldshift' => $formerShift,
            'days' => $d,
            'reserve_new_shift_to_prior_shifter_delay' => $this->reserve_new_shift_to_prior_shifter_delay,
            'accept_url' => $accept_url,
            'reject_url' => $reject_url,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onShiftBooked(ShiftBookedEvent $event)
    {
        $this->logger->info('Emailing Listener: onShiftBooked');

        $shift = $event->getShift();
        $beneficiary = $shift->getShifter();

        $router = $this->container->get('router');
        $home_url = $router->generate('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // send a "confirmation" e-mail to the beneficiary
        $emailObject = '[ESPACE MEMBRES] Réservation de ton créneau confirmée';
        $emailTo = $beneficiary->getEmail();

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
            ->to($emailTo)
        ;

        $this->automaticMailer->send('shift-booked', $email, [
            'shift' => $shift,
            'home_url' => $home_url,
        ]);

        // send an "archive" e-mail to the admin
        if (!$this->sendEmailCopyToAdminForBookedShift) {
            return;
        }

        $email = (new Email())
            ->subject('[ESPACE MEMBRES] BOOKING')
            ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
            ->to($this->shift_email['address'])
            ->replyTo($beneficiary->getEmail())
        ;

        $this->automaticMailer->send('shift-booked-copy', $email, [
            'shift' => $shift,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onShiftFreed(ShiftFreedEvent $event)
    {
        $this->logger->info('Emailing Listener: onShiftFreed');

        $shift = $event->getShift();
        $beneficiary = $event->getBeneficiary();

        // send a notification e-mail to the beneficiary
        if ($beneficiary) {
            $emailObject = '[ESPACE MEMBRES] Créneau libéré';
            $emailTo = $beneficiary->getEmail();

            $email = (new Email())
                ->subject($emailObject)
                ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
                ->to($emailTo)
            ;

            $this->automaticMailer->send('shift-freed', $email, [
                'shift' => $shift,
                'beneficiary' => $beneficiary,
            ]);
        }
    }

    /**
     * @throws \Exception
     */
    public function onShiftReminder(ShiftReminderEvent $event)
    {
        $this->logger->info('Emailing Listener: onShiftReminder');

        $shift = $event->getShift();
        $beneficiary = $shift->getShifter();

        $router = $this->container->get('router');
        $home_url = $router->generate('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $dynamicContent = $this->em->getRepository(DynamicContent::class)->findOneByCode('SHIFT_REMINDER_EMAIL');
        $dynamicContent = $dynamicContent ? $dynamicContent->getContent() : ''; // the coop may have deleted it
        $template = $this->container->get('twig')->createTemplate($dynamicContent);
        $dynamicContent = $this->container->get('twig')->render($template, ['beneficiary' => $beneficiary]);

        // send a reminder e-mail to the beneficiary
        if ($beneficiary) {
            $emailObject = '[ESPACE MEMBRES] Ton créneau';
            $emailTo = $beneficiary->getEmail();

            $email = (new Email())
                ->subject($emailObject)
                ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
                ->to($emailTo)
            ;

            $this->automaticMailer->send('shift-reminder', $email, [
                'shift' => $shift,
                'dynamicContent' => $dynamicContent,
                'home_url' => $home_url,
            ]);
        }
    }

    /**
     * @throws \Exception
     */
    public function onShiftDeleted(ShiftDeletedEvent $event)
    {
        $this->logger->info('Emailing Listener: onShiftDeleted');

        $shift = $event->getShift();
        $beneficiary = $event->getBeneficiary();

        // send a notification e-mail to the beneficiary
        if ($beneficiary) {
            $emailObject = '[ESPACE MEMBRES] Créneau supprimé';
            $emailTo = $beneficiary->getEmail();

            $email = (new Email())
                ->subject($emailObject)
                ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
                ->to($emailTo)
            ;

            $this->automaticMailer->send('shift-deleted', $email, [
                'shift' => $shift,
                'beneficiary' => $beneficiary,
            ]);
        }
    }

    /**
     * @throws \Exception
     */
    public function onShiftAlerts(ShiftAlertsEvent $event)
    {
        $this->logger->info('Emailing Listener: onShiftAlerts');

        $alerts = $event->getAlerts();
        $date = $event->getDate();
        $recipients = $event->getRecipients();

        if ($alerts && $recipients) {
            $emailObject = '[ALERTE CRENEAUX] ' . FrenchDate::format($date, 'EEEE d MMMM');
            $emailTo = $recipients;

            // the editable text (Contenus) of the alert, if the coop wrote one
            $dynamicContent = $this->em->getRepository(DynamicContent::class)->findOneByCode($event->getTemplate());
            $template = $dynamicContent ? $this->container->get('twig')->createTemplate($dynamicContent->getContent()) : null;

            $email = (new Email())
                ->subject($emailObject)
                ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
                ->to(...$emailTo)
            ;

            $this->automaticMailer->send('shift-alerts', $email, ['alerts' => $alerts, 'date' => $date], $template);
        }
    }

    /**
     * @throws \Exception
     */
    public function onMemberCycleStart(MemberCycleStartEvent $event)
    {
        $this->logger->info('Emailing Listener: onMemberCycleStart');

        $membership = $event->getMembership();
        $date = $event->getDate();
        $currentCycleShifts = $event->getCurrentCycleShifts();

        $emailObject = '[ESPACE MEMBRES] Début de ton cycle, réserve tes créneaux';
        // $emailTo: see for loop

        $router = $this->container->get('router');
        $home_url = $router->generate('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // Compute cycleShiftsDuration
        $cycleShiftsDuration = 0;
        foreach ($currentCycleShifts as $shift) {
            $cycleShiftsDuration += $shift->getDuration();
        }
        // member wont be frozen for this cycle && not a fresh new member && member still have to book
        if (!$membership->getFrozen() && $membership->getFirstShiftDate() < $date && $cycleShiftsDuration < $this->due_duration_by_cycle) {
            foreach ($membership->getBeneficiaries() as $beneficiary) {
                $email = (new Email())
                    ->subject($emailObject)
                    ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
                    ->to($beneficiary->getEmail())
                ;

                $this->automaticMailer->send('cycle-start', $email, [
                    'beneficiary' => $beneficiary,
                    'home_url' => $home_url,
                ]);
            }
        }
    }

    /**
     * @throws \Exception
     */
    public function onMemberCycleHalf(MemberCycleHalfEvent $event)
    {
        $this->logger->info('Emailing Listener: onMemberCycleHalf');

        $membership = $event->getMembership();
        $date = $event->getDate();
        $currentCycleShifts = $event->getCurrentCycleShifts();

        $emailObject = '[ESPACE MEMBRES] déjà la moitié de ton cycle, un tour sur ton espace membre ?';
        $emailTo = $membership->getMainBeneficiary()->getEmail();

        $router = $this->container->get('router');
        $home_url = $router->generate('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // Compute cycleShiftsDuration
        $cycleShiftsDuration = 0;
        foreach ($currentCycleShifts as $shift) {
            $cycleShiftsDuration += $shift->getDuration();
        }
        if ($membership->getFirstShiftDate() < $date && $cycleShiftsDuration < $this->due_duration_by_cycle) { // only if member still have to book
            $email = (new Email())
                ->subject($emailObject)
                ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
                ->to($membership->getMainBeneficiary()->getEmail())
            ;

            $this->automaticMailer->send('cycle-half', $email, [
                'membership' => $membership,
                'home_url' => $home_url,
            ]);
        }
    }

    /**
     * @throws \Exception
     */
    public function onEventProxyCreated(EventProxyCreatedEvent $event)
    {
        $this->logger->info('Emailing Listener: onEventProxyCreated');

        $proxy = $event->getProxy();

        $ownerBeneficiary = $proxy->getOwner();
        $giverMainBeneficiary = $proxy->getGiver()->getMainBeneficiary();

        // send mail to owner (the one who will vote)
        $emailObject = '[' . $proxy->getEvent()->getTitle() . '] procuration';
        $emailTo = $ownerBeneficiary->getEmail();
        $emailReplyTo = $giverMainBeneficiary->getEmail();

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
            ->to($emailTo)
            ->replyTo($emailReplyTo)
        ;

        $this->automaticMailer->send('proxy-owner', $email, [
            'proxy' => $proxy,
            'ownerBeneficiary' => $ownerBeneficiary,
            'giverMainBeneficiary' => $giverMainBeneficiary,
        ]);

        // send mail to giver (the one who cannot come to the event)
        $emailObject = '[' . $proxy->getEvent()->getTitle() . '] ta procuration';
        $emailTo = $giverMainBeneficiary->getEmail();
        $emailReplyTo = $ownerBeneficiary->getEmail();

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
            ->to($emailTo)
            ->replyTo($emailReplyTo)
        ;

        $this->automaticMailer->send('proxy-giver', $email, [
            'proxy' => $proxy,
            'ownerBeneficiary' => $ownerBeneficiary,
            'giverMainBeneficiary' => $giverMainBeneficiary,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function onCodeNew(CodeNewEvent $event)
    {
        $this->logger->info('Emailing Listener: onCodeNew');

        $code = $event->getCode();
        $old_codes = $event->getOldCodes();

        $emailObject = '[ESPACE MEMBRES] Nouveau code boîtier clefs';
        $emailTo = $code->getRegistrar()->getEmail();

        $router = $this->container->get('router');
        $code_change_done_url = $router->generate('code_change_done', ['token' => $this->swipeCardHelper->vigenereEncode($code->getRegistrar()->getUsername() . ',code:' . $code->getId() . ',ts:' . time())], UrlGeneratorInterface::ABSOLUTE_URL);

        $email = (new Email())
            ->subject($emailObject)
            ->from(new Address($this->shift_email['address'], $this->shift_email['from_name']))
            ->to($emailTo)
        ;

        $this->automaticMailer->send('code-new', $email, [
            'code' => $code,
            'codes' => $old_codes,
            'changeCodeUrl' => $code_change_done_url,
            'wiki_keys_url' => $this->wiki_keys_url,
        ]);
    }
}
