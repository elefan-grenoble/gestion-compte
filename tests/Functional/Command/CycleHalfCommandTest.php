<?php

namespace App\Tests\Functional\Command;

use App\Entity\Membership;
use App\Event\MemberCycleHalfEvent;
use App\Tests\Support\Builder\MembershipBuilder;

/**
 * app:user:cycle_half dispatches a MemberCycleHalfEvent at the midpoint of
 * each cycle. Without the ABCD cycle, the cycle length follows CYCLE_DURATION
 * and there must be exactly one midpoint per cycle, odd lengths included.
 *
 * @internal
 */
class CycleHalfCommandTest extends CommandTestCase
{
    /**
     * @dataProvider midpointsOfAnOddCycleProvider
     */
    public function testSelectsOneMidpointPerCycleWithAnOddCycleDuration(int $daysSinceFirstShift, bool $isMidpoint): void
    {
        $this->withEnv('CYCLE_TYPE', 'standard');
        $this->withEnv('CYCLE_DURATION', '21 days');
        $this->spyOn(MemberCycleHalfEvent::NAME);
        $date = new \DateTime('2026-06-30');
        $member = $this->membershipWithFirstShiftOn((clone $date)->modify("-{$daysSinceFirstShift} days")->format('Y-m-d'));

        $this->runCommand('app:user:cycle_half', ['--date' => $date->format('Y-m-d')]);

        $this->assertSame($isMidpoint ? [$member->getId()] : [], $this->notifiedMembershipIds());
    }

    public function midpointsOfAnOddCycleProvider(): array
    {
        return [
            'middle of the first cycle' => [10, true],
            'day 20: multiple of the old half, not a midpoint' => [20, false],
            'cycle boundary' => [21, false],
            'middle of the second cycle (was missed)' => [31, true],
            'multiple of 10 in the third cycle' => [40, false],
            'middle of the third cycle' => [52, true],
        ];
    }

    public function testSelectsTheMidpointOfAnEvenCycleDuration(): void
    {
        $this->withEnv('CYCLE_TYPE', 'standard');
        $this->withEnv('CYCLE_DURATION', '14 days');
        $this->spyOn(MemberCycleHalfEvent::NAME);
        $date = new \DateTime('2026-06-30');
        $onMidpoint = $this->membershipWithFirstShiftOn((clone $date)->modify('-7 days')->format('Y-m-d'));
        $this->membershipWithFirstShiftOn((clone $date)->modify('-14 days')->format('Y-m-d'));
        $secondMidpoint = $this->membershipWithFirstShiftOn((clone $date)->modify('-21 days')->format('Y-m-d'));

        $this->runCommand('app:user:cycle_half', ['--date' => $date->format('Y-m-d')]);

        $this->assertSame([$onMidpoint->getId(), $secondMidpoint->getId()], $this->notifiedMembershipIds());
    }

    /**
     * @dataProvider mondaysAfterTheWeek53Provider
     *
     * @setting CYCLE_TYPE=abcd
     */
    public function testFromTheReferenceMondayTheMidpointIsTheMondayOfWeekC(string $monday, bool $isMidpoint): void
    {
        $this->withEnv('WEEK_CYCLE_REFERENCE_MONDAY', '2026-12-28');
        $this->spyOn(MemberCycleHalfEvent::NAME);
        $member = $this->membershipWithFirstShiftOn('2025-06-02');

        $this->runCommand('app:user:cycle_half', ['--date' => $monday]);

        $this->assertSame($isMidpoint ? [$member->getId()] : [], $this->notifiedMembershipIds());
    }

    public function mondaysAfterTheWeek53Provider(): array
    {
        return [
            'week 1 of 2027, week B' => ['2027-01-04', false],
            'week 2 of 2027, week C' => ['2027-01-11', true],
            'week 3 of 2027, week C without reference' => ['2027-01-18', false],
        ];
    }

    /**
     * @return int[] ids of the memberships the dispatched events were about
     */
    private function notifiedMembershipIds(): array
    {
        $ids = array_map(static function (MemberCycleHalfEvent $event) {
            return $event->getMembership()->getId();
        }, $this->dispatched(MemberCycleHalfEvent::NAME));
        sort($ids);

        return $ids;
    }

    private function membershipWithFirstShiftOn(string $date): Membership
    {
        return static::persist(MembershipBuilder::aMembership()->withFirstShiftDate(new \DateTime($date))->build());
    }
}
