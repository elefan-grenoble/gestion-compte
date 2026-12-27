<?php

namespace App\Tests\Integration;

use App\Entity\HelloassoPayment;
use App\Event\HelloassoEvent;
use App\Providers\Helloasso\HelloassoPaymentHandler;
use App\Tests\Support\HelloassoApiPayloads;
use App\Tests\Support\PersistsEntities;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Recording the payments HelloAsso reports (webhook, manual add, command).
 *
 * @internal
 */
class HelloassoPaymentHandlerTest extends KernelTestCase
{
    use HelloassoApiPayloads;
    use PersistsEntities;

    /** @var HelloassoPaymentHandler */
    private $handler;

    protected function setUp(): void
    {
        static::bootKernel();
        $this->handler = static::$container->get(HelloassoPaymentHandler::class);
    }

    /**
     * @dataProvider amountsInCents
     */
    public function testANewPaymentIsSavedWithItsAmountInEuros(int $cents, float $euros): void
    {
        // HelloAsso writes the offset of the date: here the one of the instance, whatever its time zone.
        $date = (new \DateTime('2026-03-01 10:00:00'))->format(\DateTimeInterface::ATOM);
        $saved = $this->handler->savePayments([static::apiPayment(9001, $cents, 'Payer@Example.org', $date)]);

        $this->assertCount(1, $saved);
        static::entityManager()->clear();
        $payment = static::entityManager()->getRepository(HelloassoPayment::class)->findOneBy(['paymentId' => 9001]);
        $this->assertSame($euros, $payment->getAmount());
        $this->assertSame('Payer@Example.org', $payment->getEmail());
        $this->assertSame(['Paula', 'Payer', 'Authorized', 777], [$payment->getPayerFirstName(), $payment->getPayerLastName(), $payment->getStatus(), $payment->getCampaignId()]);
        $this->assertSame('2026-03-01 10:00:00', $payment->getDate()->format('Y-m-d H:i:s'));
        $this->assertNull($payment->getRegistration());
    }

    /**
     * @return array<string, array{int, float}>
     */
    public function amountsInCents(): array
    {
        return ['round euros' => [3500, 35.0], 'cents' => [1550, 15.5], 'one cent' => [1, 0.01], 'zero' => [0, 0.0]];
    }

    public function testAPaymentAlreadyKnownIsNotSavedNorAnnouncedAgain(): void
    {
        $announced = [];
        static::$container->get('event_dispatcher')->addListener(HelloassoEvent::PAYMENT_AFTER_SAVE, function (HelloassoEvent $event) use (&$announced) {
            $announced[] = $event->getPayment()->getPaymentId();
        });

        $first = $this->handler->savePayments([static::apiPayment(9002)]);
        $second = $this->handler->savePayments([static::apiPayment(9002, 9900), static::apiPayment(9003)]);

        $this->assertCount(1, $first);
        $this->assertSame([9003], array_map(function (HelloassoPayment $p) {
            return $p->getPaymentId();
        }, $second));
        $this->assertSame([9002, 9003], $announced);
        static::entityManager()->clear();
        $this->assertSame(35.0, static::entityManager()->getRepository(HelloassoPayment::class)->findOneBy(['paymentId' => 9002])->getAmount());
        $this->assertSame(2, static::entityManager()->getRepository(HelloassoPayment::class)->count(['paymentId' => [9002, 9003]]));
    }

    public function testTheEventIsSentOnceThePaymentHasAnIdentifier(): void
    {
        $ids = [];
        static::$container->get('event_dispatcher')->addListener(HelloassoEvent::PAYMENT_AFTER_SAVE, function (HelloassoEvent $event) use (&$ids) {
            $ids[] = $event->getPayment()->getId();
        });

        $this->handler->savePayments([static::apiPayment(9004)]);

        $this->assertCount(1, $ids);
        $this->assertGreaterThan(0, $ids[0]);
    }
}
