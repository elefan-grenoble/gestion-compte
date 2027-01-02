<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Job;
use App\Entity\Membership;
use App\Entity\Shift;
use App\Entity\TimeLog;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Editing the hours of a bucket of the planning, when one of its shifts is
 * booked. Without a card reader, that shift was credited when it was booked,
 * by a time log dated at its start and worth its duration: the log follows
 * the new hours, as long as the shift is still to come.
 *
 * @internal
 */
class BookingBucketEditTimeLogTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    public function testMovingABookedShiftToComeMovesItsTimeLog(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('+5 days 09:00'));
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postBucket($client, $booked, new \DateTime('+19 days 09:00'), new \DateTime('+19 days 12:00'));

        $this->assertTrue($client->getResponse()->isRedirect('/booking/admin'), 'Answered ' . $client->getResponse()->getStatusCode());
        $this->assertSame((new \DateTime('+19 days 09:00'))->format('Y-m-d H:i'), static::reloaded($booked)->getStart()->format('Y-m-d H:i'));
        $this->assertSame([[(new \DateTime('+19 days 09:00'))->format('Y-m-d H:i'), 180]], $this->timeLogs($member));
    }

    public function testShorteningABookedShiftToComeLowersItsTimeLog(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('+5 days 09:00'));
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postBucket($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 11:00'));

        $this->assertBucketEdited($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 11:00'));
        $this->assertSame([[(new \DateTime('+5 days 09:00'))->format('Y-m-d H:i'), 120]], $this->timeLogs($member));
    }

    public function testAllTheBookedShiftsOfTheBucketFollow(): void
    {
        $first = static::aMembership();
        $second = static::aMembership();
        $start = new \DateTime('+5 days 09:00');
        $booked = $this->aBookedShift($first, $start);
        $this->aBookedShift($second, $start, $booked->getJob());
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postBucket($client, $booked, new \DateTime('+6 days 14:00'), new \DateTime('+6 days 16:00'));

        $expected = [[(new \DateTime('+6 days 14:00'))->format('Y-m-d H:i'), 120]];
        $this->assertSame($expected, $this->timeLogs($first));
        $this->assertSame($expected, $this->timeLogs($second));
    }

    public function testAPastShiftKeepsItsTimeLog(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('-5 days 09:00'));
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postBucket($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 11:00'));

        $this->assertBucketEdited($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 11:00'));
        $this->assertSame([[(new \DateTime('-5 days 09:00'))->format('Y-m-d H:i'), 180]], $this->timeLogs($member));
    }

    /**
     * A shift of the past moved to the future kept its log: changing its job
     * afterwards, when its former and new starts are both to come, still
     * leaves that log alone.
     */
    public function testChangingOnlyTheJobKeepsATimeLogDatedElsewhere(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('+5 days 09:00'), null, new \DateTime('-5 days 09:00'));
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');
        $otherJob = $this->aJob();

        $this->postBucket($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 12:00'), $otherJob);

        $this->assertBucketEdited($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 12:00'));
        $this->assertSame($otherJob->getId(), static::reloaded($booked)->getJob()->getId());
        $this->assertSame([[(new \DateTime('-5 days 09:00'))->format('Y-m-d H:i'), 180]], $this->timeLogs($member));
    }

    public function testChangingOnlyTheJobLeavesTheTimeLogOfTheBookingAsItIs(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('+5 days 09:00'));
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');
        $otherJob = $this->aJob();

        $this->postBucket($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 12:00'), $otherJob);

        $this->assertBucketEdited($client, $booked, new \DateTime('+5 days 09:00'), new \DateTime('+5 days 12:00'));
        $this->assertSame($otherJob->getId(), static::reloaded($booked)->getJob()->getId());
        $this->assertSame([[(new \DateTime('+5 days 09:00'))->format('Y-m-d H:i'), 180]], $this->timeLogs($member));
    }

    public function testMovingAShiftAgainKeepsATimeLogDatedElsewhere(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('+5 days 09:00'), null, new \DateTime('-5 days 09:00'));
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postBucket($client, $booked, new \DateTime('+6 days 14:00'), new \DateTime('+6 days 16:00'));

        $this->assertBucketEdited($client, $booked, new \DateTime('+6 days 14:00'), new \DateTime('+6 days 16:00'));
        $this->assertSame([[(new \DateTime('-5 days 09:00'))->format('Y-m-d H:i'), 180]], $this->timeLogs($member));
    }

    public function testAShiftMovedToThePastKeepsItsTimeLog(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('+5 days 09:00'));
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postBucket($client, $booked, new \DateTime('-5 days 09:00'), new \DateTime('-5 days 11:00'));

        $this->assertBucketEdited($client, $booked, new \DateTime('-5 days 09:00'), new \DateTime('-5 days 11:00'));
        $this->assertSame([[(new \DateTime('+5 days 09:00'))->format('Y-m-d H:i'), 180]], $this->timeLogs($member));
    }

    public function testAFreeShiftGetsNoTimeLog(): void
    {
        $free = static::persist(ShiftBuilder::aShift()->startingAt(new \DateTime('+5 days 09:00'))->lasting(180)->forJob($this->aJob())->build());
        $before = static::entityManager()->getRepository(TimeLog::class)->count([]);
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postBucket($client, $free, new \DateTime('+6 days 09:00'), new \DateTime('+6 days 11:00'));

        $this->assertSame((new \DateTime('+6 days 09:00'))->format('Y-m-d H:i'), static::reloaded($free)->getStart()->format('Y-m-d H:i'));
        $this->assertSame($before, static::entityManager()->getRepository(TimeLog::class)->count([]));
    }

    /**
     * With a card reader, a shift is credited when it is validated: a log
     * found on a shift to come is not the one of its booking.
     */
    public function testWithACardReaderNoTimeLogIsTouched(): void
    {
        $member = static::aMembership();
        $booked = $this->aBookedShift($member, new \DateTime('+5 days 09:00'));

        static::withEnv(['USE_CARD_READER_TO_VALIDATE_SHIFTS' => 'true'], function () use ($booked): void {
            static::ensureKernelShutdown();
            $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');
            $this->postBucket($client, $booked, new \DateTime('+6 days 09:00'), new \DateTime('+6 days 11:00'));
            $this->assertBucketEdited($client, $booked, new \DateTime('+6 days 09:00'), new \DateTime('+6 days 11:00'));
        });
        static::ensureKernelShutdown();

        $this->assertSame([[(new \DateTime('+5 days 09:00'))->format('Y-m-d H:i'), 180]], $this->timeLogs($member));
    }

    private function aJob(): Job
    {
        $job = new Job();
        $job->setName('bucket-edit-job-' . uniqid());
        $job->setColor('#cccccc');
        $job->setMinShifterAlert(2);
        $job->setEnabled(true);

        return static::persist($job);
    }

    /**
     * A three-hour shift booked by the member, with what booking writes without
     * a card reader: the time of the shift, at its start (or at $loggedAt, for
     * a log that an earlier change left where it was).
     */
    private function aBookedShift(Membership $member, \DateTime $start, ?Job $job = null, ?\DateTime $loggedAt = null): Shift
    {
        $shift = ShiftBuilder::aShift()->startingAt($start)->lasting(180)->forJob($job ?? $this->aJob())->bookedBy($member->getMainBeneficiary())->build();
        static::persist($shift);

        $log = new TimeLog();
        $log->setMembership($member);
        $log->setType(TimeLog::TYPE_SHIFT_VALIDATED);
        $log->setTime(180);
        $log->setCreatedAt($loggedAt ?? clone $shift->getStart());
        $log->setShift($shift);
        static::persist($log);

        return $shift;
    }

    /**
     * @return array<int, array{string, int}> date and time of the logs of the member
     */
    private function timeLogs(Membership $member): array
    {
        static::entityManager()->clear();
        $logs = [];
        foreach (static::entityManager()->getRepository(TimeLog::class)->findBy(['membership' => $member->getId()], ['id' => 'ASC']) as $log) {
            $logs[] = [$log->getCreatedAt()->format('Y-m-d H:i'), $log->getTime()];
        }

        return $logs;
    }

    /**
     * The edit was accepted, and the shift has its new hours.
     */
    private function assertBucketEdited(KernelBrowser $client, Shift $shift, \DateTime $start, \DateTime $end): void
    {
        $this->assertTrue($client->getResponse()->isRedirect('/booking/admin'), 'Answered ' . $client->getResponse()->getStatusCode());
        $reloaded = static::reloaded($shift);
        $this->assertSame($start->format('Y-m-d H:i'), $reloaded->getStart()->format('Y-m-d H:i'));
        $this->assertSame($end->format('Y-m-d H:i'), $reloaded->getEnd()->format('Y-m-d H:i'));
    }

    private function postBucket(KernelBrowser $client, Shift $shift, \DateTime $start, \DateTime $end, ?Job $job = null): void
    {
        static::postForm($client, '/booking/bucket/' . $shift->getId() . '/edit', 'App_shift', [
            'start' => ['date' => $start->format('Y-m-d'), 'time' => $start->format('H:i')],
            'end' => ['date' => $end->format('Y-m-d'), 'time' => $end->format('H:i')],
            'job' => ($job ?? $shift->getJob())->getId(),
        ]);
    }
}
