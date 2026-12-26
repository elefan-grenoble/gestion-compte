<?php

namespace App\Tests\Support;

use App\Service\WeekCycleService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Dates of the cycles, as the application counts the weeks.
 *
 * @internal
 */
trait CycleScenarios
{
    /**
     * The first and the last day of a coming cycle, as the application counts
     * the weeks (the test does not depend on the day it runs).
     *
     * The end is read from the application too, not computed from the start:
     * the weeks of a cycle do not always follow each other every 7 days.
     *
     * @return array{string, string} Y-m-d
     */
    protected static function aCycle(KernelBrowser $client): array
    {
        /** @var WeekCycleService $weekCycle */
        $weekCycle = $client->getContainer()->get('week_cycle_service');
        $from = new \DateTimeImmutable('+8 days');

        $start = $weekCycle->getDaysOfCycleWeek(0, 1, $from, 12)[1];
        foreach ($weekCycle->getDaysOfCycleWeek(3, 7, $from, 16) as $end) {
            if ($end > $start) {
                return [$start, $end];
            }
        }

        throw new \LogicException('No end of cycle after ' . $start);
    }
}
