<?php

namespace App\Tests\Integration;

use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Event\ShiftBookedEvent;
use App\Event\ShiftInvalidatedEvent;
use App\Event\ShiftValidatedEvent;
use App\Service\ShiftBookingService;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\PersistsEntities;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * ShiftBookingService writes the booking and the validation of a shift and
 * dispatches the events that follow. The tests give it a dispatcher of their
 * own, to observe the events without triggering the listeners (time logs,
 * emails).
 *
 * @internal
 */
class ShiftBookingServiceTest extends KernelTestCase
{
    use PersistsEntities;

    /** @var object[] */
    private $events = [];

    /** @var ShiftBookingService */
    private $service;

    protected function setUp(): void
    {
        static::bootKernel();
        $this->events = [];
        $dispatcher = new EventDispatcher();
        foreach ([ShiftBookedEvent::NAME, ShiftValidatedEvent::NAME, ShiftInvalidatedEvent::NAME] as $name) {
            $dispatcher->addListener($name, function ($event) {
                $this->events[] = $event;
            });
        }
        $this->service = new ShiftBookingService(static::entityManager(), $dispatcher);
    }

    public function testBookingSetsTheShifterTheBookerAndTheFirstShiftDate(): void
    {
        $beneficiary = $this->aBeneficiary();
        $booker = $this->aBeneficiary()->getUser();
        $shift = $this->aShift(ShiftBuilder::aShift()->build());

        $this->service->book($shift, $beneficiary, $booker, true, false);

        static::entityManager()->clear();
        $saved = static::entityManager()->find(Shift::class, $shift->getId());
        $this->assertSame($beneficiary->getId(), $saved->getShifter()->getId());
        $this->assertSame($booker->getId(), $saved->getBooker()->getId());
        $this->assertNotNull($saved->getBookedTime());
        $this->assertTrue($saved->isFixe());
        $this->assertNull($saved->getLastShifter());
        $this->assertEquals(new \DateTime('today'), $saved->getShifter()->getMembership()->getFirstShiftDate());
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(ShiftBookedEvent::class, $this->events[0]);
        $this->assertFalse($this->events[0]->isFromAdmin());
    }

    public function testTheFirstShiftDateOfTheMembershipIsKept(): void
    {
        $beneficiary = $this->aBeneficiary();
        $first = new \DateTime('2020-01-06');
        $beneficiary->getMembership()->setFirstShiftDate($first);
        static::persist($beneficiary->getMembership());
        $shift = $this->aShift(ShiftBuilder::aShift()->build());

        $this->service->book($shift, $beneficiary, null, false, false);

        $this->assertEquals($first, $beneficiary->getMembership()->getFirstShiftDate());
    }

    public function testAnExistingBookerIsKeptUnlessItIsAnAdmin(): void
    {
        $previousBooker = $this->aBeneficiary()->getUser();
        $other = $this->aBeneficiary()->getUser();
        $shifter = $this->aBeneficiary();
        $shift = $this->aShift(ShiftBuilder::aShift()->build());
        $shift->setBooker($previousBooker);

        $this->service->book($shift, $shifter, $other, false, false);
        $this->assertSame($previousBooker, $shift->getBooker(), 'A member books again a shift that was booked for them');

        $this->service->book($shift, $shifter, $other, false, true);
        $this->assertSame($other, $shift->getBooker(), 'An admin is the booker');
        $this->assertTrue($this->events[1]->isFromAdmin());
    }

    public function testValidatingMarksTheShiftAndDispatchesTheValidation(): void
    {
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($this->aBeneficiary())->build());

        $this->service->setParticipation($shift, true);

        $this->assertTrue($shift->getWasCarriedOut());
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(ShiftValidatedEvent::class, $this->events[0]);
    }

    public function testInvalidatingMarksTheShiftAndDispatchesTheInvalidationForTheShifter(): void
    {
        $shifter = $this->aBeneficiary();
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($shifter)->carriedOut()->build());

        $this->service->setParticipation($shift, false);

        $this->assertFalse((bool) $shift->getWasCarriedOut());
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(ShiftInvalidatedEvent::class, $this->events[0]);
        $this->assertSame($shifter, $this->events[0]->getBeneficiary());
    }

    private function aShift(Shift $shift): Shift
    {
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    private function aBeneficiary(): Beneficiary
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles('ROLE_USER')))
                ->build()
        )->getMainBeneficiary();
    }
}
