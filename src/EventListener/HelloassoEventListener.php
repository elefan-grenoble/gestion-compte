<?php

namespace App\EventListener;

use App\Entity\HelloassoPayment;
use App\Entity\Registration;
use App\Entity\User;
use App\Event\HelloassoEvent;
use App\Helper\SwipeCard;
use App\Mail\AutomaticMailer;
use Doctrine\ORM\EntityManager;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class HelloassoEventListener
{
    protected $em;
    protected $container;

    /** @var AutomaticMailer */
    protected $automaticMailer;
    protected $member_email;
    private SwipeCard $swipeCardHelper;

    public function __construct(EntityManager $entityManager, Container $container, AutomaticMailer $automaticMailer, SwipeCard $swipeCardHelper)
    {
        $this->swipeCardHelper = $swipeCardHelper;
        $this->em = $entityManager;
        $this->container = $container;
        $this->automaticMailer = $automaticMailer;
        $this->member_email = $this->container->getParameter('emails.member');
    }

    public function onPaymentAfterSave(HelloassoEvent $event)
    {
        $payment = $event->getPayment();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => strtolower($payment->getEmail())]);
        if ($user) {
            $this->linkPaymentToUser($user, $payment);
        } else {
            $url = $this->container->get('router')->generate('helloasso_resolve_orphan', [
                'id' => $payment->getId(),
                'code' => urlencode($this->swipeCardHelper->vigenereEncode($payment->getEmail())),
            ], UrlGeneratorInterface::ABSOLUTE_URL);

            $needInfo = (new Email())
                ->subject('Merci ' . $payment->getPayerFirstName() . ', mais qui es-tu ?')
                ->from(new Address($this->member_email['address'], $this->member_email['from_name']))
                ->to($payment->getEmail())
            ;

            $this->automaticMailer->send('helloasso-unknown-payer', $needInfo, [
                'firstname' => $payment->getPayerFirstName(),
                'email' => $payment->getEmail(),
                'project_name' => $this->container->getParameter('project_name'),
                'url' => $url,
            ]);
            // throw new \LogicException('user not found');
        }
    }

    public function onOrphanSolve(HelloassoEvent $event)
    {
        $payment = $event->getPayment();
        $user = $event->getUser();
        if ($user) {
            $this->linkPaymentToUser($user, $payment);
        }
    }

    protected function linkPaymentToUser(User $user, HelloassoPayment $payment)
    {
        $beneficiary = $user->getBeneficiary();
        if ($beneficiary) {
            $membership = $beneficiary->getMembership();
            if (!$this->container->get('membership_service')->canRegister($membership)) {
                // throw new \LogicException('user cannot register yet');
                $this->container->get('event_dispatcher')->dispatch(new HelloassoEvent($payment, $user), HelloassoEvent::TOO_EARLY);
            } else {
                $registration = new Registration();
                $registration->setAmount($payment->getAmount());
                $registration->setCreatedAt($payment->getDate()); // created at payment date

                if ($membership->getLastRegistration()) {
                    $expire = clone $this->container->get('membership_service')->getExpire($membership);
                    if ($expire >= $payment->getDate()) { // not yet expired
                        $expire->modify('+1 day');
                        $registration->setDate($expire);
                    } else {
                        $registration->setDate($payment->getDate());
                    }
                } else { // first registration
                    $registration->setDate($payment->getDate());
                }

                $registration->setHelloassoPayment($payment);
                $registration->setMode(Registration::TYPE_HELLOASSO);
                $registration->setMembership($membership);

                $this->em->persist($registration);
                $payment->setRegistration($registration);
                $membership->addRegistration($registration);

                // if account closed, re-open
                if ($membership->isWithdrawn()) {
                    $membership->setWithdrawn(false);
                }
                $this->em->persist($membership);

                $this->em->flush();

                $this->container->get('event_dispatcher')->dispatch(new HelloassoEvent($payment, $beneficiary->getUser()), HelloassoEvent::RE_REGISTRATION_SUCCESS);
            }
        } else {
            throw new \LogicException('user without beneficiary');
        }
    }
}
