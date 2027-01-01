<?php

namespace App\Tests\Integration;

use App\Entity\HelloassoPayment;
use App\Entity\Membership;
use App\Entity\Registration;
use App\Event\HelloassoEvent;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UniqueSequence;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\PersistsEntities;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;

/**
 * A HelloAsso payment becomes a registration of the member who paid
 * (HelloassoEventListener::linkPaymentToUser). The registration lasts
 * REGISTRATION_DURATION (1 year in .env.test) and may be renewed in the 28
 * days before it ends.
 *
 * @internal
 */
class HelloassoLinkPaymentTest extends KernelTestCase
{
    use MailerAssertionsTrait;
    use PersistsEntities;

    protected function setUp(): void
    {
        static::bootKernel();
    }

    public function testTheFirstPaymentOfAMemberWithoutRegistrationStartsOnThePaymentDate(): void
    {
        $paid = new \DateTime('-3 days');
        $membership = $this->aMember([]);
        $payment = $this->aPayment($membership, $paid, 25.5);

        $this->announce($payment);

        $registration = $this->registrationOf($payment);
        $this->assertSame($paid->format('Y-m-d H:i'), $registration->getDate()->format('Y-m-d H:i'));
        $this->assertSame($paid->format('Y-m-d H:i'), $registration->getCreatedAt()->format('Y-m-d H:i'));
        $this->assertSame(25.5, (float) $registration->getAmount());
        $this->assertSame(Registration::TYPE_HELLOASSO, $registration->getMode());
        $this->assertSame($membership->getId(), $registration->getMembership()->getId());
        $this->assertEmailCount(1);
        $this->assertEmailHeaderSame($this->getMailerMessage(0), 'subject', '[ESPACE MEMBRES] Adhésion helloasso bien reçue !');
    }

    /**
     * Renewing a few days before the end: the new year starts the day after
     * the current one ends, the member loses nothing.
     *
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAnEarlyRenewalStartsTheDayAfterTheCurrentRegistrationEnds(): void
    {
        $last = new \DateTime('today -340 days');
        $membership = $this->aMember([$last]);
        $payment = $this->aPayment($membership, new \DateTime('-1 day'));

        $this->announce($payment);

        $this->assertSame((clone $last)->modify('+1 year')->format('Y-m-d'), $this->registrationOf($payment)->getDate()->format('Y-m-d'));
        $this->assertEmailHeaderSame($this->getMailerMessage(0), 'subject', '[ESPACE MEMBRES] Re-adhésion helloasso bien reçue !');
    }

    /**
     * Renewing after the end: the new year starts on the payment date.
     *
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testALateRenewalStartsOnThePaymentDate(): void
    {
        $membership = $this->aMember([new \DateTime('today -400 days')]);
        $paid = new \DateTime('-2 days');
        $payment = $this->aPayment($membership, $paid);

        $this->announce($payment);

        $this->assertSame($paid->format('Y-m-d H:i'), $this->registrationOf($payment)->getDate()->format('Y-m-d H:i'));
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAClosedAccountIsReopenedByItsPayment(): void
    {
        $membership = $this->aMember([new \DateTime('today -400 days')], true);
        $payment = $this->aPayment($membership, new \DateTime('-2 days'));

        $this->announce($payment);

        $this->assertNotNull($this->registrationOf($payment));
        static::entityManager()->clear();
        $this->assertFalse(static::entityManager()->find(Membership::class, $membership->getId())->isWithdrawn());
    }

    /**
     * Paying again long before the end of the current registration changes
     * nothing: the payer is told it is too early.
     */
    public function testAPaymentMuchTooEarlyIsNotRegisteredAndThePayerIsTold(): void
    {
        $membership = $this->aMember([new \DateTime('today -100 days')]);
        $payment = $this->aPayment($membership, new \DateTime('-1 day'));

        $this->announce($payment);

        static::entityManager()->clear();
        $this->assertNull(static::entityManager()->find(HelloassoPayment::class, $payment->getId())->getRegistration());
        $this->assertSame(1, static::entityManager()->find(Membership::class, $membership->getId())->getRegistrations()->count());
        $this->assertEmailCount(1);
        $this->assertEmailHeaderSame($this->getMailerMessage(0), 'subject', '[ESPACE MEMBRES] Oups ! il et trop tôt pour ré-adhérer !');
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testThePayerIsFoundWhateverTheCaseOfTheEmailHelloassoSends(): void
    {
        $membership = $this->aMember([new \DateTime('today -400 days')]);
        $payment = $this->aPayment($membership, new \DateTime('-2 days'), 35.0, strtoupper($membership->getMainBeneficiary()->getUser()->getEmail()));

        $this->announce($payment);

        $this->assertNotNull($this->registrationOf($payment));
    }

    /**
     * @param \DateTime[] $registrationDates
     */
    private function aMember(array $registrationDates, bool $withdrawn = false): Membership
    {
        $user = UserBuilder::aUser()->withEmail('payer-' . UniqueSequence::next() . '@example.org');
        $membership = static::persist(MembershipBuilder::aMembership()
            ->registeredOn(...$registrationDates)
            ->withdrawn($withdrawn)
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser($user))
            ->build());
        // The listener reads the member as the database holds it.
        static::entityManager()->clear();

        return $membership;
    }

    private function aPayment(Membership $membership, \DateTime $date, float $amount = 35.0, ?string $email = null): HelloassoPayment
    {
        $payment = new HelloassoPayment();
        $payment->setPaymentId(UniqueSequence::next());
        $payment->setDate($date);
        $payment->setAmount($amount);
        $payment->setEmail($email ?? $membership->getMainBeneficiary()->getUser()->getEmail());
        $payment->setPayerFirstName('Paula');
        $payment->setPayerLastName('Payer');
        $payment->setStatus('Authorized');

        return static::persist($payment);
    }

    private function announce(HelloassoPayment $payment): void
    {
        static::$container->get('event_dispatcher')->dispatch(new HelloassoEvent($payment, null), HelloassoEvent::PAYMENT_AFTER_SAVE);
    }

    private function registrationOf(HelloassoPayment $payment): ?Registration
    {
        static::entityManager()->clear();

        return static::entityManager()->find(HelloassoPayment::class, $payment->getId())->getRegistration();
    }
}
