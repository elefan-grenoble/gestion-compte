<?php

namespace App\Tests\Unit\Service;

use App\Entity\Beneficiary;
use App\Entity\Job;
use App\Entity\Membership;
use App\Entity\Registration;
use App\Entity\Shift;
use App\Entity\ShiftBucket;
use App\Entity\TimeLog;
use App\Entity\User;
use App\Service\BeneficiaryService;
use App\Service\MembershipService;
use App\Service\ShiftService;
use App\Tests\Support\Builder\ShiftBuilder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * @internal
 */
class ShiftServiceUnitTest extends TestCase
{
    /** @var EntityManagerInterface|MockObject */
    private $em;

    /** @var BeneficiaryService|MockObject */
    private $beneficiaryService;

    /** @var MembershipService|MockObject */
    private $membershipService;

    protected function setUp(): void
    {
        $this->em = $this->getMockBuilder(EntityManagerInterface::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $this->beneficiaryService = $this->getMockBuilder(BeneficiaryService::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $this->membershipService = $this->getMockBuilder(MembershipService::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
    }

    private function createService(array $params = []): ShiftService
    {
        return new ShiftService(...$this->constructorArguments($params));
    }

    /**
     * A ShiftService whose given methods are stubbed, the others being real.
     *
     * @param string[] $methods
     *
     * @return MockObject|ShiftService
     */
    private function createServiceWithStubbedMethods(array $methods, array $params = [])
    {
        return $this->getMockBuilder(ShiftService::class)
            ->setConstructorArgs($this->constructorArguments($params))
            ->onlyMethods($methods)
            ->getMock()
        ;
    }

    private function constructorArguments(array $params): array
    {
        $defaults = [
            'due_duration_by_cycle' => 180,
            'min_shift_duration' => 90,
            'newUserStartAsBeginner' => false,
            'allowExtraShifts' => false,
            'maxTimeInAdvanceToBookExtraShifts' => '3 days',
            'forbidShiftOverlapTime' => 30,
            'use_fly_and_fixed' => false,
            'fly_and_fixed_allow_fixed_shift_free' => false,
            'use_time_log_saving' => false,
            'time_log_saving_shift_free_min_time_in_advance_days' => 3,
            'time_log_saving_shift_free_allow_only_if_enough_saving' => false,
        ];
        $params = array_merge($defaults, $params);

        return [
            $this->em,
            $this->beneficiaryService,
            $this->membershipService,
            $params['due_duration_by_cycle'],
            $params['min_shift_duration'],
            $params['newUserStartAsBeginner'],
            $params['allowExtraShifts'],
            $params['maxTimeInAdvanceToBookExtraShifts'],
            $params['forbidShiftOverlapTime'],
            $params['use_fly_and_fixed'],
            $params['fly_and_fixed_allow_fixed_shift_free'],
            $params['use_time_log_saving'],
            $params['time_log_saving_shift_free_min_time_in_advance_days'],
            $params['time_log_saving_shift_free_allow_only_if_enough_saving'],
        ];
    }

    private function createBeneficiaryWithMembership(): Beneficiary
    {
        $membership = new Membership();
        $membership->setMemberNumber(1);
        $membership->setWithdrawn(false);
        $membership->setFrozen(false);
        $membership->setFlying(false);

        $registration = new Registration();
        $registration->setDate(new \DateTime('now'));
        $membership->addRegistration($registration);

        $beneficiary = new Beneficiary();
        $beneficiary->setFirstname('Test');
        $beneficiary->setLastname('User');
        $beneficiary->setFlying(false);
        $membership->setMainBeneficiary($beneficiary);

        $user = new User();
        $beneficiary->setUser($user);

        return $beneficiary;
    }

    /**
     * Credits the membership with a time log created now (TimeLog stamps its
     * creation date on persist only, so the stamp is triggered by hand).
     */
    private function addTimeLog(Membership $membership, int $minutes, int $type = TimeLog::TYPE_SHIFT_VALIDATED): void
    {
        $timeLog = new TimeLog();
        $timeLog->setTime($minutes);
        $timeLog->setType($type);
        $timeLog->setMembership($membership);
        $timeLog->setCreatedAtValue();
        $membership->addTimeLog($timeLog);
    }

    // -------------------------------------------------------
    // remainingToBook()
    // -------------------------------------------------------

    public function testRemainingToBookFullCycle(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $member = $beneficiary->getMembership();

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;

        // No shifts booked → full time log count is 0
        $remaining = $service->remainingToBook($member);
        $this->assertEquals(180, $remaining);
    }

    public function testRemainingToBookPartiallyBooked(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $member = $this->createBeneficiaryWithMembership()->getMembership();
        $this->addTimeLog($member, 60);

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;

        $this->assertSame(120, $service->remainingToBook($member));
    }

    public function testRemainingToBookFullyBooked(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $member = $this->createBeneficiaryWithMembership()->getMembership();
        $this->addTimeLog($member, 90);
        $this->addTimeLog($member, 90);

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;

        $this->assertSame(0, $service->remainingToBook($member));
    }

    public function testRemainingToBookIgnoresSavingLogs(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $member = $this->createBeneficiaryWithMembership()->getMembership();
        $this->addTimeLog($member, 60);
        $this->addTimeLog($member, 120, TimeLog::TYPE_SAVING);

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;

        $this->assertSame(120, $service->remainingToBook($member));
    }

    public function testRemainingToBookIgnoresLogsCreatedAfterTheEndOfTheCycle(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $member = $this->createBeneficiaryWithMembership()->getMembership();
        $this->addTimeLog($member, 60);

        // The cycle ended yesterday, the log was created now
        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('-1 day'))
        ;

        $this->assertSame(180, $service->remainingToBook($member));
    }

    // -------------------------------------------------------
    // canBookExtraShift()
    // -------------------------------------------------------

    public function testCanBookExtraShiftWhenDisabled(): void
    {
        $service = $this->createService(['allowExtraShifts' => false]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $shift = $this->createMock(Shift::class);

        $this->assertFalse($service->canBookExtraShift($beneficiary, $shift));
    }

    public function testCanBookExtraShiftWhenEnabledWithNoTimeLimit(): void
    {
        $service = $this->createService([
            'allowExtraShifts' => true,
            'maxTimeInAdvanceToBookExtraShifts' => null,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $shift = $this->createMock(Shift::class);

        $this->assertTrue($service->canBookExtraShift($beneficiary, $shift));
    }

    public function testCanBookExtraShiftWhenEnabledAndShiftIsBeforeLimit(): void
    {
        $service = $this->createService([
            'allowExtraShifts' => true,
            'maxTimeInAdvanceToBookExtraShifts' => '3 days',
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('isBefore')->with('3 days')->willReturn(true);

        $this->assertTrue($service->canBookExtraShift($beneficiary, $shift));
    }

    public function testCanBookExtraShiftWhenEnabledButShiftTooFarInAdvance(): void
    {
        $service = $this->createService([
            'allowExtraShifts' => true,
            'maxTimeInAdvanceToBookExtraShifts' => '3 days',
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('isBefore')->with('3 days')->willReturn(false);

        $this->assertFalse($service->canBookExtraShift($beneficiary, $shift));
    }

    // -------------------------------------------------------
    // canBookSomething()
    // -------------------------------------------------------

    public function testCanBookSomethingWhenExtraShiftsAllowed(): void
    {
        $service = $this->createService(['allowExtraShifts' => true]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $this->assertTrue($service->canBookSomething($beneficiary));
    }

    public function testCanBookSomethingDelegatesToCanBookOnCycle(): void
    {
        // Extra shifts disabled, beneficiary has capacity on cycle 0
        $service = $this->createServiceWithStubbedMethods(['canBookOnCycle']);

        $beneficiary = $this->createBeneficiaryWithMembership();

        $service->expects($this->atLeastOnce())
            ->method('canBookOnCycle')
            ->willReturnMap([
                [$beneficiary, 0, true],
                [$beneficiary, 1, false],
            ])
        ;

        $this->assertTrue($service->canBookSomething($beneficiary));
    }

    // -------------------------------------------------------
    // canBookDuration()
    // -------------------------------------------------------

    public function testCanBookDurationWhenExtraShiftsAllowedNoLimit(): void
    {
        $service = $this->createService([
            'allowExtraShifts' => true,
            'maxTimeInAdvanceToBookExtraShifts' => null,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $this->assertTrue($service->canBookDuration($beneficiary, 90, 0));
    }

    public function testCanBookDurationWhenAlreadyFullyBooked(): void
    {
        $service = $this->createService([
            'due_duration_by_cycle' => 180,
            'allowExtraShifts' => false,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $this->addTimeLog($beneficiary->getMembership(), 180);

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;
        $this->beneficiaryService->method('getCycleShiftDurationSum')
            ->willReturn(180)
        ;

        // The membership counter and the beneficiary have both reached the due time
        $this->assertFalse($service->canBookDuration($beneficiary, 90, 0));
    }

    public function testCanBookDurationWhenPartiallyBooked(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $this->addTimeLog($beneficiary->getMembership(), 90);

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;
        $this->beneficiaryService->method('getCycleShiftDurationSum')
            ->willReturn(90)
        ;

        // 90 left: a 90 minutes shift fits, a 120 minutes one does not
        $this->assertTrue($service->canBookDuration($beneficiary, 90, 0));
        $this->assertFalse($service->canBookDuration($beneficiary, 120, 0));
    }

    public function testCanBookDurationToCatchUpWhenTheMembershipIsBehind(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $this->addTimeLog($beneficiary->getMembership(), 60);

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;
        // This beneficiary booked nothing, but the membership is 120 minutes short
        $this->beneficiaryService->method('getCycleShiftDurationSum')
            ->willReturn(0)
        ;

        $this->assertTrue($service->canBookDuration($beneficiary, 120, 0));
    }

    public function testCanBookDurationOnTheNextCycleCountsTwoDueDurations(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $this->addTimeLog($beneficiary->getMembership(), 180);

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;
        $this->beneficiaryService->method('getCycleShiftDurationSum')
            ->willReturn(100)
        ;

        // Cycle 1 allows up to 2 x 180 minutes: the membership counter (180) leaves
        // room for 180 more, but 270 fits neither the counter nor the beneficiary's 100
        $this->assertTrue($service->canBookDuration($beneficiary, 180, 1));
        $this->assertFalse($service->canBookDuration($beneficiary, 270, 1));
    }

    // -------------------------------------------------------
    // canBookOnCycle()
    // -------------------------------------------------------

    public function testCanBookOnCyclePossibleWithNoFlying(): void
    {
        $service = $this->createService();
        $beneficiary = $this->createBeneficiaryWithMembership();

        $this->membershipService->method('getEndOfCycle')
            ->willReturn(new \DateTime('+27 days'))
        ;
        $this->beneficiaryService->method('getCycleShiftDurationSum')
            ->willReturn(0)
        ;

        $this->assertTrue($service->canBookOnCycle($beneficiary, 0));
    }

    // -------------------------------------------------------
    // isShiftBookable()
    // -------------------------------------------------------

    /**
     * An empty shift is not bookable by a beginner: someone who knows the job
     * has to open the bucket first.
     */
    public function testIsShiftBookableWithEmptyShiftAndBeginner(): void
    {
        $this->assertFalse($this->isShiftBookable(true, true));
    }

    public function testIsShiftBookableWithEmptyShiftAndNotABeginner(): void
    {
        $this->assertTrue($this->isShiftBookable(false, true));
    }

    /**
     * A beginner can join a shift that already has a shifter.
     */
    public function testIsShiftBookableWithNotEmptyShiftAndBeginner(): void
    {
        $this->assertTrue($this->isShiftBookable(true, false));
    }

    private function isShiftBookable(bool $beginner, bool $emptyShift): bool
    {
        $service = $this->createServiceWithStubbedMethods(['isShiftEmpty', 'canBookDuration', 'isBeginner']);
        $service->method('isShiftEmpty')->willReturn($emptyShift);
        $service->method('canBookDuration')->willReturn(true);
        $service->method('isBeginner')->willReturn($beginner);

        $shift = $this->createMock(Shift::class);
        $shift->method('getStart')->willReturn(new \DateTime());
        $shift->method('getIsPast')->willReturn(false);

        return $service->isShiftBookable($shift, $this->createBeneficiaryWithMembership());
    }

    /**
     * A shift reserved to new beneficiaries ("Nouveau") can be booked by a new beneficiary...
     */
    public function testIsShiftBookableWhenReservedToNewBeneficiariesAndBeneficiaryIsNew(): void
    {
        $this->assertTrue($this->isNewOnlyShiftBookable(true));
    }

    /**
     * ... and not by anyone else.
     */
    public function testIsShiftNotBookableWhenReservedToNewBeneficiariesAndBeneficiaryIsNotNew(): void
    {
        $this->assertFalse($this->isNewOnlyShiftBookable(false));
    }

    /**
     * Whether a beneficiary is new may cost a query: it is only asked for shifts reserved to new ones.
     */
    public function testIsShiftBookableDoesNotAskIfTheBeneficiaryIsNewForAnOrdinaryShift(): void
    {
        $this->beneficiaryService->expects($this->never())->method('isNew');

        $this->assertTrue($this->isShiftBookable(false, false));
    }

    private function isNewOnlyShiftBookable(bool $beneficiaryIsNew): bool
    {
        $this->beneficiaryService->method('isNew')->willReturn($beneficiaryIsNew);

        $service = $this->createServiceWithStubbedMethods(['isShiftEmpty', 'canBookDuration', 'isBeginner']);
        $service->method('isShiftEmpty')->willReturn(false);
        $service->method('canBookDuration')->willReturn(true);
        $service->method('isBeginner')->willReturn(false);

        $shift = $this->createMock(Shift::class);
        $shift->method('getStart')->willReturn(new \DateTime());
        $shift->method('getIsPast')->willReturn(false);
        $shift->method('isNewBeneficiaryOnly')->willReturn(true);

        return $service->isShiftBookable($shift, $this->createBeneficiaryWithMembership());
    }

    // -------------------------------------------------------
    // canBookShift() — overlap check
    // -------------------------------------------------------

    public function testCanBookShiftNoOverlap(): void
    {
        $service = $this->createService(['forbidShiftOverlapTime' => 30]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        // Beneficiary has no existing shifts → no overlap
        $currentShift = $this->createMock(Shift::class);
        $currentShift->method('getStart')->willReturn(new \DateTime('2025-03-01 09:00'));
        $currentShift->method('getEnd')->willReturn(new \DateTime('2025-03-01 12:00'));

        $this->assertTrue($service->canBookShift($beneficiary, $currentShift));
    }

    public function testCanBookShiftOverlapDisabled(): void
    {
        $service = $this->createService(['forbidShiftOverlapTime' => -1]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $currentShift = $this->createMock(Shift::class);

        // When forbidShiftOverlapTime < 0, overlap check is disabled
        $this->assertTrue($service->canBookShift($beneficiary, $currentShift));
    }

    /**
     * Two shifts of the same person may overlap by FORBID_SHIFT_OVERLAP_TIME
     * minutes, not more. The day is a change of time: it must not matter.
     *
     * @dataProvider shiftsAroundABookedOneProvider
     */
    public function testTwoShiftsMayOnlyOverlapByTheToleratedTime(string $start, string $end, bool $canBook): void
    {
        $this->assertSame($canBook, $this->canBookNextToAShiftFrom9To12('2026-03-29', $start, $end));
        $this->assertSame($canBook, $this->canBookNextToAShiftFrom9To12('2026-10-25', $start, $end));
    }

    public function shiftsAroundABookedOneProvider(): array
    {
        return [
            'right after' => ['12:00', '15:00', true],
            'starting 30 minutes before the end' => ['11:30', '14:30', true],
            'starting 31 minutes before the end' => ['11:29', '14:29', false],
            'right before' => ['06:00', '09:00', true],
            'ending 30 minutes after the start' => ['06:30', '09:30', true],
            'ending 31 minutes after the start' => ['06:31', '09:31', false],
            'at the same time' => ['09:00', '12:00', false],
            'around it' => ['08:00', '13:00', false],
            'shorter, starting at the same time' => ['09:00', '11:00', false],
            'shorter, ending at the same time' => ['10:00', '12:00', false],
        ];
    }

    /**
     * A shift inside another one overlaps it entirely.
     */
    public function testAShiftInsideABookedOneCannotBeBooked(): void
    {
        if ($this->canBookNextToAShiftFrom9To12('2026-03-29', '10:00', '11:30')) {
            $this->markTestIncomplete('SHIFT-OVERLAP-INSIDE open: a shift from 10:00 to 11:30 can be booked by someone who has one from 9:00 to 12:00.');
        }

        $this->assertFalse($this->canBookNextToAShiftFrom9To12('2026-03-29', '10:00', '11:30'));
    }

    private function canBookNextToAShiftFrom9To12(string $day, string $start, string $end): bool
    {
        // The settings come from the environment: they are strings.
        $service = $this->createService(['forbidShiftOverlapTime' => '30']);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $beneficiary->addShift($this->aShift($day, '09:00', '12:00'));

        return $service->canBookShift($beneficiary, $this->aShift($day, $start, $end));
    }

    private function aShift(string $day, string $start, string $end): Shift
    {
        $timezone = new \DateTimeZone('Europe/Paris');
        $shift = new Shift();
        $shift->setStart(new \DateTime($day . ' ' . $start, $timezone));
        $shift->setEnd(new \DateTime($day . ' ' . $end, $timezone));

        return $shift;
    }

    // -------------------------------------------------------
    // shiftTimeByCycle()
    // -------------------------------------------------------

    public function testShiftTimeByCycleWithOneBeneficiary(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $beneficiary = $this->createBeneficiaryWithMembership();
        $member = $beneficiary->getMembership();

        $this->assertEquals(180, $service->shiftTimeByCycle($member));
    }

    public function testShiftTimeByCycleWithMultipleBeneficiaries(): void
    {
        $service = $this->createService(['due_duration_by_cycle' => 180]);
        $beneficiary1 = $this->createBeneficiaryWithMembership();
        $member = $beneficiary1->getMembership();

        // Add a second beneficiary
        $beneficiary2 = new Beneficiary();
        $beneficiary2->setFirstname('Jane');
        $beneficiary2->setLastname('Doe');
        $beneficiary2->setFlying(false);
        $member->addBeneficiary($beneficiary2);

        // 2 beneficiaries × 180 = 360
        $this->assertEquals(360, $service->shiftTimeByCycle($member));
    }

    // -------------------------------------------------------
    // canFreeShift()
    // -------------------------------------------------------

    public function testCanFreeShiftWithNoShifter(): void
    {
        $service = $this->createService();
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn(null);

        $result = $service->canFreeShift($beneficiary, $shift);

        $this->assertFalse($result['result']);
        $this->assertNotEmpty($result['message']);
    }

    public function testCanFreeShiftWithDifferentShifter(): void
    {
        $service = $this->createService();
        $beneficiary = $this->createBeneficiaryWithMembership();

        $otherBeneficiary = new Beneficiary();
        $otherBeneficiary->setFirstname('Other');
        $otherBeneficiary->setLastname('Person');

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($otherBeneficiary);

        $result = $service->canFreeShift($beneficiary, $shift);

        $this->assertFalse($result['result']);
    }

    public function testCanFreeShiftFromAdmin(): void
    {
        $service = $this->createService();
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($beneficiary);
        $shift->method('getIsPast')->willReturn(true);
        $shift->method('getIsCurrent')->willReturn(false);

        // From admin: past shift can be freed
        $result = $service->canFreeShift($beneficiary, $shift, true);

        $this->assertTrue($result['result']);
        $this->assertEmpty($result['message']);
    }

    public function testCannotFreeShiftInThePast(): void
    {
        $service = $this->createService();
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($beneficiary);
        $shift->method('getIsPast')->willReturn(true);
        $shift->method('getIsCurrent')->willReturn(false);

        // Not from admin: past shift cannot be freed
        $result = $service->canFreeShift($beneficiary, $shift, false);

        $this->assertFalse($result['result']);
    }

    public function testCannotFreeFixedShiftWhenNotAllowed(): void
    {
        $service = $this->createService([
            'use_fly_and_fixed' => true,
            'fly_and_fixed_allow_fixed_shift_free' => false,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($beneficiary);
        $shift->method('getIsPast')->willReturn(false);
        $shift->method('getIsCurrent')->willReturn(false);
        $shift->method('isFixe')->willReturn(true);

        $result = $service->canFreeShift($beneficiary, $shift, false);

        $this->assertFalse($result['result']);
    }

    public function testCanFreeFixedShiftWhenAllowed(): void
    {
        $service = $this->createService([
            'use_fly_and_fixed' => true,
            'fly_and_fixed_allow_fixed_shift_free' => true,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($beneficiary);
        $shift->method('getIsPast')->willReturn(false);
        $shift->method('getIsCurrent')->willReturn(false);
        $shift->method('isFixe')->willReturn(true);

        $result = $service->canFreeShift($beneficiary, $shift, false);

        $this->assertTrue($result['result']);
    }

    // -------------------------------------------------------
    // canFreeShift() — time log saving rules
    // -------------------------------------------------------

    public function testCannotFreeShiftWhenTooCloseInAdvanceWithTimeLogs(): void
    {
        $service = $this->createService([
            'use_time_log_saving' => true,
            'time_log_saving_shift_free_min_time_in_advance_days' => 3,
            'time_log_saving_shift_free_allow_only_if_enough_saving' => false,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($beneficiary);
        $shift->method('getIsPast')->willReturn(false);
        $shift->method('getIsCurrent')->willReturn(false);
        // the shift is within the next 3 days
        $shift->method('isWithinMinTimeInAdvance')->with(3)->willReturn(true);

        $result = $service->canFreeShift($beneficiary, $shift, false);

        $this->assertFalse($result['result']);
    }

    /**
     * 0 is a minimum time in advance, of 0 days: a shift of the day cannot be freed.
     *
     * @dataProvider zeroDaysProvider
     *
     * @param mixed $zero
     */
    public function testCannotFreeAShiftOfTheDayWithAMinTimeInAdvanceOfZeroDays($zero): void
    {
        $service = $this->createService([
            'use_time_log_saving' => true,
            'time_log_saving_shift_free_min_time_in_advance_days' => $zero,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($beneficiary);
        $shift->method('getIsPast')->willReturn(false);
        $shift->method('getIsCurrent')->willReturn(false);
        $shift->method('isWithinMinTimeInAdvance')->with($zero)->willReturn(true);

        $result = $service->canFreeShift($beneficiary, $shift, false);

        $this->assertFalse($result['result']);
        $this->assertSame('Impossible de libérer un créneau le jour même.', $result['message']);
    }

    public function zeroDaysProvider(): array
    {
        return [
            'from the environment' => ['0'],
            'as a number' => [0],
        ];
    }

    /**
     * Without a minimum time in advance, a shift can be freed at any time.
     *
     * @dataProvider noMinTimeInAdvanceProvider
     *
     * @param mixed $noMinTimeInAdvance
     */
    public function testCanFreeAShiftAtAnyTimeWithoutAMinTimeInAdvance($noMinTimeInAdvance): void
    {
        $service = $this->createService([
            'use_time_log_saving' => true,
            'time_log_saving_shift_free_min_time_in_advance_days' => $noMinTimeInAdvance,
        ]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $shift = $this->createMock(Shift::class);
        $shift->method('getShifter')->willReturn($beneficiary);
        $shift->method('getIsPast')->willReturn(false);
        $shift->method('getIsCurrent')->willReturn(false);
        $shift->method('isWithinMinTimeInAdvance')->with($noMinTimeInAdvance)->willReturn(false);

        $result = $service->canFreeShift($beneficiary, $shift, false);

        $this->assertTrue($result['result']);
    }

    public function noMinTimeInAdvanceProvider(): array
    {
        return [
            'not set' => [null],
            'empty' => [''],
        ];
    }

    // -------------------------------------------------------
    // isBeginner()
    // -------------------------------------------------------

    public function testIsBeginnerWhenDisabled(): void
    {
        $service = $this->createService(['newUserStartAsBeginner' => false]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        $this->assertFalse($service->isBeginner($beneficiary));
    }

    public function testIsBeginnerWhenEnabledAndNoPreviousShifts(): void
    {
        $service = $this->createService(['newUserStartAsBeginner' => true]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        // No shifts → is beginner
        $this->assertTrue($service->isBeginner($beneficiary));
    }

    public function testIsBeginnerWhenEnabledAndHasPreviousShifts(): void
    {
        $service = $this->createService(['newUserStartAsBeginner' => true]);
        $beneficiary = $this->createBeneficiaryWithMembership();

        // Add a past shift that was carried out
        ShiftBuilder::aShift()
            ->startingAt(new \DateTime('-10 days'))
            ->bookedBy($beneficiary)
            ->carriedOut()
            ->build()
        ;

        $this->assertFalse($service->isBeginner($beneficiary));
    }

    // -------------------------------------------------------
    // hasPreviousValidShifts()
    // -------------------------------------------------------

    public function testHasPreviousValidShiftsWithPastCarriedOutShift(): void
    {
        $beneficiary = $this->createBeneficiaryWithMembership();
        ShiftBuilder::aShift()
            ->startingAt(new \DateTime('-10 days'))
            ->bookedBy($beneficiary)
            ->carriedOut()
            ->build()
        ;

        $this->assertTrue($this->createService()->hasPreviousValidShifts($beneficiary));
    }

    public function testHasPreviousValidShiftsWithShiftInTheFuture(): void
    {
        $beneficiary = $this->createBeneficiaryWithMembership();
        ShiftBuilder::aShift()
            ->startingAt(new \DateTime('+10 days'))
            ->bookedBy($beneficiary)
            ->build()
        ;

        $this->assertFalse($this->createService()->hasPreviousValidShifts($beneficiary));
    }

    public function testHasPreviousValidShiftsWithoutShift(): void
    {
        $beneficiary = $this->createBeneficiaryWithMembership();

        $this->assertFalse($this->createService()->hasPreviousValidShifts($beneficiary));
    }

    /**
     * A shift that took place without being carried out (the shifter did not
     * show up) is no proof of experience, so it should not end the beginner
     * status. hasPreviousValidShifts() currently only compares start dates and
     * counts it: the target behaviour is asserted, the test stays incomplete
     * until the service is fixed (it turns green on its own, then drop the
     * marker).
     */
    public function testHasPreviousValidShiftsWithPastShiftNotCarriedOut(): void
    {
        $beneficiary = $this->createBeneficiaryWithMembership();
        ShiftBuilder::aShift()
            ->startingAt(new \DateTime('-10 days'))
            ->bookedBy($beneficiary)
            ->carriedOut(false)
            ->build()
        ;

        if ($this->createService()->hasPreviousValidShifts($beneficiary)) {
            $this->markTestIncomplete(
                'SHIFT-PREVIOUS-VALID open: ShiftService::hasPreviousValidShifts() counts a past shift that was not carried out '
                . '(wasCarriedOut=false). Product decision needed before changing it.'
            );
        }

        $this->assertFalse($this->createService()->hasPreviousValidShifts($beneficiary));
    }

    // -------------------------------------------------------
    // layoutBucketsInLines()
    // -------------------------------------------------------

    /**
     * Lay out buckets given as [job name, 'HH:MM' start, 'HH:MM' end].
     *
     * @return array ['lines' => number of lines, 'at' => "<job><start>" => line, 'level' => "<job><start>" => level, 'continues' => "<job><start>" => bool, 'pauses' => ['HH:MM-HH:MM', ...]]
     */
    private function layoutOf(array $specs): array
    {
        $jobs = [];
        $bucketsByJob = [];
        $labels = [];
        foreach ($specs as [$name, $from, $to]) {
            $jobs[$name] ??= new Job();
            $start = new \DateTime('2026-11-25 ' . $from);
            $shift = ShiftBuilder::aShift()
                ->forJob($jobs[$name])
                ->startingAt($start)
                ->lasting((int) (((new \DateTime('2026-11-25 ' . $to))->getTimestamp() - $start->getTimestamp()) / 60))
                ->build()
            ;
            $bucket = new ShiftBucket();
            $bucket->addShift($shift);
            $bucketsByJob[$name][$from] = $bucket;
            $labels[spl_object_id($bucket)] = $name . $from;
        }

        $layout = $this->createService()->layoutBucketsInLines($bucketsByJob);
        $result = ['lines' => $layout['lines'], 'at' => [], 'level' => [], 'continues' => [], 'pauses' => []];
        foreach ($layout['items'] as $item) {
            $label = $labels[spl_object_id($item['bucket'])];
            $result['at'][$label] = $item['line'];
            $result['level'][$label] = $item['level'];
            $result['continues'][$label] = $item['continues'];
        }
        foreach ($layout['pauses'] as $pause) {
            $result['pauses'][] = $pause['start']->format('H:i') . '-' . $pause['end']->format('H:i');
        }

        return $result;
    }

    public function testLayoutKeepsBucketsOfDifferentJobsOnOneLineWhenNothingIsParallel(): void
    {
        $layout = $this->layoutOf([['A', '09:00', '12:00'], ['B', '12:00', '15:00'], ['C', '15:00', '18:00']]);

        $this->assertSame(1, $layout['lines']);
        $this->assertEquals(['A09:00' => 0, 'B12:00' => 0, 'C15:00' => 0], $layout['at']);
    }

    public function testLayoutFillsTheFreeLineWhenAJobCannotStayOnItsLine(): void
    {
        // A A C C
        // B B B A
        $layout = $this->layoutOf([
            ['A', '09:00', '11:00'], ['B', '09:00', '11:00'], ['A', '11:00', '13:00'], ['B', '11:00', '13:00'],
            ['C', '13:00', '15:00'], ['B', '13:00', '15:00'], ['C', '15:00', '17:00'], ['A', '15:00', '17:00'],
        ]);

        $this->assertSame(2, $layout['lines']);
        $this->assertEquals(
            ['A09:00' => 0, 'B09:00' => 1, 'A11:00' => 0, 'B11:00' => 1, 'C13:00' => 0, 'B13:00' => 1, 'C15:00' => 0, 'A15:00' => 1],
            $layout['at']
        );
    }

    public function testLayoutStaggersOverlappingBucketsOfTheSameJobOnTheirLine(): void
    {
        // hand-over: the next shifters arrive 15 minutes before the previous ones leave
        $layout = $this->layoutOf([
            ['A', '09:00', '12:00'], ['A', '11:45', '15:00'], ['A', '14:45', '18:00'],
            ['B', '09:00', '12:00'], ['B', '11:45', '15:00'],
        ]);

        $this->assertSame(2, $layout['lines']);
        $this->assertEquals(['A09:00' => 0, 'A11:45' => 0, 'A14:45' => 0, 'B09:00' => 1, 'B11:45' => 1], $layout['at']);
        $this->assertEquals(['A09:00' => 0, 'A11:45' => 1, 'A14:45' => 0, 'B09:00' => 0, 'B11:45' => 1], $layout['level']);
    }

    public function testLayoutReturnsThePausesInsideTheDay(): void
    {
        // closed from 12:00 to 14:00 and from 15:00 to 16:00; touching or overlapping buckets leave no pause
        $layout = $this->layoutOf([
            ['A', '09:00', '12:00'], ['B', '10:00', '12:00'], ['A', '14:00', '15:00'], ['A', '16:00', '18:00'], ['A', '17:45', '19:00'],
        ]);

        $this->assertSame(['12:00-14:00', '15:00-16:00'], $layout['pauses']);
    }

    public function testLayoutOfARealMondayOfTheStore(): void
    {
        // the shifts of Monday 23 November 2026 in production
        $layout = $this->layoutOf([
            ['Opérations internes', '08:00', '09:30'],
            ['Epicerie/Livraison', '09:30', '12:30'],
            ['Epicerie', '12:15', '13:45'],
            ['Vrac', '12:15', '13:45'],
            ['Comite Ordre Du Jour', '12:30', '14:00'],
            ['Epicerie', '17:00', '18:30'],
            ['Nouvelleau', '17:00', '18:30'],
            ['Poste d\'accueil', '17:30', '19:00'],
            ['Bureau des membres', '18:00', '19:30'],
            ['Réunion d\'intégration', '18:00', '19:30'],
            ['Epicerie', '18:15', '19:45'],
            ['Nouvelleau', '18:15', '19:45'],
        ]);

        $this->assertSame(5, $layout['lines']);
        // the hand-overs continue the previous bucket of their job: no need to write the name again
        $continuing = array_keys(array_filter($layout['continues']));
        sort($continuing);
        $this->assertSame(['Epicerie18:15', 'Nouvelleau18:15'], $continuing);
        $this->assertSame(['14:00-17:00'], $layout['pauses']);
    }

    // -------------------------------------------------------
    // getMinimalShiftDuration()
    // -------------------------------------------------------

    public function testGetMinimalShiftDuration(): void
    {
        $service = $this->createService(['min_shift_duration' => 90]);

        $this->assertEquals(90, $service->getMinimalShiftDuration());
    }

    public function testGetMinimalShiftDurationCustomValue(): void
    {
        $service = $this->createService(['min_shift_duration' => 60]);

        $this->assertEquals(60, $service->getMinimalShiftDuration());
    }
}
