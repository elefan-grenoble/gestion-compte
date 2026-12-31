<?php

namespace App\Tests\Integration;

use App\Entity\Beneficiary;
use App\Entity\Job;
use App\Entity\ProcessUpdate;
use App\Entity\Shift;
use App\Entity\ShiftFreeLog;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\PersistsEntities;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Repository queries whose result the callers use as a number, or whose
 * boundaries decide who is counted: counts, strict and inclusive bounds,
 * ordering. The database is not empty (other classes leave their fixtures):
 * every test counts what it created, for a job or a member of its own, or in
 * a time range nobody else uses.
 *
 * @internal
 */
class RepositoryResultsTest extends KernelTestCase
{
    use PersistsEntities;

    protected function setUp(): void
    {
        static::bootKernel();
    }

    public function testTheUnreadProcessUpdatesAreThoseStrictlyAfterTheDateAndBeforeTheMaximum(): void
    {
        foreach (['2040-01-05 10:00', '2040-01-10 10:00', '2040-01-20 10:00'] as $date) {
            $update = new ProcessUpdate();
            $update->setDate(new \DateTime($date));
            $update->setTitle('Update ' . $date);
            $update->setDescription('Something changed');
            static::persist($update);
        }
        $repository = static::entityManager()->getRepository(ProcessUpdate::class);

        $this->assertSame(3, (int) $repository->countFrom(new \DateTime('2040-01-01')));
        $this->assertSame(2, (int) $repository->countFrom(new \DateTime('2040-01-05 10:00')), 'strictly after the date');
        $this->assertSame(1, (int) $repository->countFrom(new \DateTime('2040-01-05 10:00'), new \DateTime('2040-01-20 10:00')), 'strictly before the maximum');
        $this->assertSame(0, (int) $repository->countFrom(new \DateTime('2041-01-01')));
        $this->assertIsNumeric($repository->countFrom(new \DateTime('2040-01-01')), 'the news badge and its JSON answer are numbers');
    }

    public function testTheShiftsOfABeneficiaryAreCountedByStatusAsIntegers(): void
    {
        $beneficiary = $this->aBeneficiary();
        $this->aShift($beneficiary, '-10 days 09:00', true);
        $this->aShift($beneficiary, '-9 days 09:00', true);
        $this->aShift($beneficiary, '-8 days 09:00', false); // missed
        $this->aShift($beneficiary, '+8 days 09:00', false); // to come
        $repository = static::entityManager()->getRepository(Shift::class);

        $this->assertSame(2, $repository->getBeneficiaryShiftCount($beneficiary, null, true, true));
        $this->assertSame(1, $repository->getBeneficiaryShiftCount($beneficiary, null, false, true), 'the missed one only: the other is still to come');
        $this->assertSame(2, $repository->getBeneficiaryShiftCount($beneficiary, null, false, false), 'the missed one and the one to come');
        $this->assertSame(0, $repository->getBeneficiaryShiftCount($this->aBeneficiary(), null, true, true));
    }

    public function testTheMissedShiftsOfAMemberAreTheUncarriedOnesOfTheCycle(): void
    {
        $beneficiary = $this->aBeneficiary();
        $member = $beneficiary->getMembership();
        $this->aShift($beneficiary, '-10 days 09:00', false);
        $this->aShift($beneficiary, '-9 days 09:00', false);
        $this->aShift($beneficiary, '-8 days 09:00', true);
        $this->aShift($beneficiary, '-40 days 09:00', false); // before the cycle
        $repository = static::entityManager()->getRepository(Shift::class);

        $count = $repository->getMemberShiftMissedCount($member, new \DateTime('-20 days'), new \DateTime('-1 day'));

        $this->assertSame(2, $count);
    }

    public function testFreedShiftsAreCountedPerBeneficiaryAndPerMemberWithTheDelayInAdvance(): void
    {
        $beneficiary = $this->aBeneficiary();
        $soon = $this->aShift($beneficiary, '+1 day 09:00', false);
        $later = $this->aShift($beneficiary, '+5 days 09:00', false);
        $this->aFreeLog($beneficiary, $soon);
        $this->aFreeLog($beneficiary, $later);
        $repository = static::entityManager()->getRepository(ShiftFreeLog::class);
        $from = new \DateTime('yesterday');
        $until = new \DateTime('+30 days');

        $this->assertSame(2, $repository->getBeneficiaryShiftFreedCount($beneficiary));
        $this->assertSame(2, $repository->getMemberShiftFreedCount($beneficiary->getMembership(), $from, $until));
        // The delay comes from the configuration as a string: "2" and 2 count the same.
        $this->assertSame(1, $repository->getMemberShiftFreedCount($beneficiary->getMembership(), $from, $until, 2));
        $this->assertSame(1, $repository->getMemberShiftFreedCount($beneficiary->getMembership(), $from, $until, '2'));
        $this->assertCount(1, $repository->getMemberShiftFreed($beneficiary->getMembership(), $from, $until, '2'));
        // 0 is a delay too (only a shift freed after its start is within it); an empty one is none.
        $this->assertSame(0, $repository->getMemberShiftFreedCount($beneficiary->getMembership(), $from, $until, '0'));
        $this->assertCount(0, $repository->getMemberShiftFreed($beneficiary->getMembership(), $from, $until, 0));
        $this->assertSame(2, $repository->getMemberShiftFreedCount($beneficiary->getMembership(), $from, $until, ''));
    }

    public function testTheLastShiftedIsTheLatestShiftThatAlreadyEnded(): void
    {
        $beneficiary = $this->aBeneficiary();
        $this->aShift($beneficiary, '-20 days 09:00', true);
        $latest = $this->aShift($beneficiary, '-5 days 09:00', true);
        $this->aShift($beneficiary, '+5 days 09:00', false);
        $this->aShift($this->aBeneficiary(), '-1 day 09:00', true);

        $found = static::entityManager()->getRepository(Shift::class)->findLastShifted($beneficiary);

        $this->assertSame($latest->getId(), $found->getId());
        $this->assertNull(static::entityManager()->getRepository(Shift::class)->findLastShifted($this->aBeneficiary()));
    }

    public function testShiftsFromADateAreStrictlyAfterItAndEndBeforeTheMaximumInOrder(): void
    {
        $job = $this->aJob();
        $late = $this->aShiftOfJob($job, '2040-03-06 14:00');
        $early = $this->aShiftOfJob($job, '2040-03-06 09:00');
        $this->aShiftOfJob($job, '2040-03-05 09:00'); // before
        $this->aShiftOfJob($job, '2040-03-08 09:00'); // after the maximum
        $this->aShiftOfJob($this->aJob(), '2040-03-06 10:00'); // other job
        $repository = static::entityManager()->getRepository(Shift::class);

        $found = $repository->findFrom(new \DateTime('2040-03-05 09:00'), new \DateTime('2040-03-07 00:00'), $job);

        $this->assertSame([$early->getId(), $late->getId()], array_map(static function (Shift $shift) {
            return $shift->getId();
        }, $found));
        $this->assertCount(3, $repository->findFrom(new \DateTime('2040-03-05 08:59'), new \DateTime('2040-03-07 00:00'), $job), 'start strictly after: the shift starting at the date is excluded');
    }

    public function testOnlyTheShiftsHappeningNowAreInProgress(): void
    {
        $job = $this->aJob();
        $now = $this->aShiftOfJob($job, '-1 hour', 180);
        $this->aShiftOfJob($job, '-5 hours', 60);
        $this->aShiftOfJob($job, '+2 hours', 60);

        $ids = array_map(static function (Shift $shift) {
            return $shift->getId();
        }, static::entityManager()->getRepository(Shift::class)->findInProgress());

        $this->assertContains($now->getId(), $ids);
        $this->assertCount(1, array_intersect($ids, array_map(static function (Shift $shift) {
            return $shift->getId();
        }, $job->getShifts()->toArray())));
    }

    public function testTheBucketOfAShiftListsTheBookedShiftsFirstAndOnlyTheSameJobAndHours(): void
    {
        $job = $this->aJob();
        $beneficiary = $this->aBeneficiary();
        $free = $this->aShiftOfJob($job, '2040-03-06 09:00');
        $booked = ShiftBuilder::aShift()->startingAt(new \DateTime('2040-03-06 09:00'))->forJob($job)->bookedBy($beneficiary)->build();
        static::persist($booked);
        $this->aShiftOfJob($job, '2040-03-06 14:00');
        $this->aShiftOfJob($this->aJob(), '2040-03-06 09:00');

        $bucket = static::entityManager()->getRepository(Shift::class)->findBucket($free);

        $this->assertSame([$booked->getId(), $free->getId()], array_map(static function (Shift $shift) {
            return $shift->getId();
        }, $bucket));
    }

    private function aBeneficiary(): Beneficiary
    {
        return static::persist(MembershipBuilder::aMembership()->build())->getMainBeneficiary();
    }

    private function aJob(): Job
    {
        $job = new Job();
        $job->setName('job-' . uniqid());
        $job->setColor('#cccccc');
        $job->setMinShifterAlert(2);
        $job->setEnabled(true);

        return static::persist($job);
    }

    private function aShift(Beneficiary $beneficiary, string $start, bool $carriedOut): Shift
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->bookedBy($beneficiary)->carriedOut($carriedOut)->build();
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    private function aShiftOfJob(Job $job, string $start, int $minutes = 180): Shift
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->lasting($minutes)->forJob($job)->build();
        static::persist($shift);

        return $shift;
    }

    private function aFreeLog(Beneficiary $beneficiary, Shift $shift): ShiftFreeLog
    {
        $log = new ShiftFreeLog();
        $log->setBeneficiary($beneficiary);
        $log->setShift($shift);
        $log->setShiftString('shift');
        $log->setFixe(false);

        return static::persist($log);
    }
}
