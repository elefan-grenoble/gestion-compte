<?php

namespace App\Tests\Unit\Service;

use App\Service\ShiftOccupancyService;
use PHPUnit\Framework\TestCase;

/**
 * Periods, slots, weekly rates and distribution of the occupancy page.
 * 2031-03-03 is a Monday.
 *
 * @internal
 *
 * @covers \App\Service\ShiftOccupancyService
 */
class ShiftOccupancyServiceTest extends TestCase
{
    /**
     * @dataProvider periodProvider
     */
    public function testResolvePeriod(string $kind, string $today, int $days, string $first, string $last, string $label): void
    {
        $period = (new ShiftOccupancyService())->resolvePeriod($kind, new \DateTimeImmutable($today . ' 15:30'), $days);

        $this->assertSame($first, $period['start']->format('Y-m-d H:i'));
        $this->assertSame($last, $period['end']->format('Y-m-d H:i'));
        $this->assertSame($label, $period['label']);
        $this->assertSame($kind, $period['kind']);
    }

    public function periodProvider(): array
    {
        return [
            'today' => ['day', '2031-03-05', 7, '2031-03-05 00:00', '2031-03-05 00:00', 'Dans la journée'],
            'rest of the week starts tomorrow' => ['rest_of_week', '2031-03-05', 7, '2031-03-06 00:00', '2031-03-09 00:00', 'Jusqu\'à la fin de la semaine'],
            'rest of the week on a Saturday is the Sunday' => ['rest_of_week', '2031-03-08', 7, '2031-03-09 00:00', '2031-03-09 00:00', 'Jusqu\'à la fin de la semaine'],
            'next week from a Monday' => ['next_week', '2031-03-03', 7, '2031-03-10 00:00', '2031-03-16 00:00', 'Semaine prochaine'],
            'next week from a Sunday' => ['next_week', '2031-03-09', 7, '2031-03-10 00:00', '2031-03-16 00:00', 'Semaine prochaine'],
            'fortnight' => ['fortnight', '2031-03-05', 7, '2031-03-10 00:00', '2031-03-23 00:00', 'Quinzaine à venir'],
            'next days start tomorrow' => ['days', '2031-03-05', 7, '2031-03-06 00:00', '2031-03-12 00:00', '7 prochains jours'],
            'one next day is tomorrow' => ['days', '2031-03-05', 1, '2031-03-06 00:00', '2031-03-06 00:00', 'Demain'],
            'the most next days' => ['days', '2031-03-05', 31, '2031-03-06 00:00', '2031-04-05 00:00', '31 prochains jours'],
        ];
    }

    public function testResolvePeriodCountsTheDaysBothEndsIncluded(): void
    {
        $service = new ShiftOccupancyService();

        $this->assertSame(1, $service->resolvePeriod('day', new \DateTimeImmutable('2031-03-05'))['days']);
        $this->assertSame(14, $service->resolvePeriod('fortnight', new \DateTimeImmutable('2031-03-05'))['days']);
        // across the change to summer time (2031-03-30)
        $this->assertSame(31, $service->resolvePeriod('days', new \DateTimeImmutable('2031-03-05'), 31)['days']);
    }

    public function testResolvePeriodOfAChosenRange(): void
    {
        $period = (new ShiftOccupancyService())->resolvePeriod(
            'range',
            new \DateTimeImmutable('2031-03-05'),
            7,
            new \DateTime('2031-01-01 10:00'),
            new \DateTime('2031-01-31 23:00')
        );

        $this->assertSame('2031-01-01 00:00', $period['start']->format('Y-m-d H:i'));
        $this->assertSame('2031-01-31 00:00', $period['end']->format('Y-m-d H:i'));
        $this->assertSame(31, $period['days']);
        $this->assertSame('Période choisie', $period['label']);
    }

    /**
     * @dataProvider invalidPeriodProvider
     */
    public function testResolvePeriodRefusesAnInvalidPeriod(string $kind, string $today, int $days, ?string $start, ?string $end, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        (new ShiftOccupancyService())->resolvePeriod(
            $kind,
            new \DateTimeImmutable($today),
            $days,
            null === $start ? null : new \DateTimeImmutable($start),
            null === $end ? null : new \DateTimeImmutable($end)
        );
    }

    public function invalidPeriodProvider(): array
    {
        return [
            'unknown kind' => ['month', '2031-03-05', 7, null, null, 'Période inconnue'],
            'nothing left of the week on a Sunday' => ['rest_of_week', '2031-03-09', 7, null, null, 'Il ne reste plus de jour'],
            'no next day' => ['days', '2031-03-05', 0, null, null, 'entre 1 et 31'],
            'too many next days' => ['days', '2031-03-05', 32, null, null, 'entre 1 et 31'],
            'range without its end' => ['range', '2031-03-05', 7, '2031-03-05', null, 'premier et le dernier jour'],
            'range without its start' => ['range', '2031-03-05', 7, null, '2031-03-05', 'premier et le dernier jour'],
            'range backwards' => ['range', '2031-03-05', 7, '2031-03-06', '2031-03-05', 'précède'],
            'range too long' => ['range', '2031-03-05', 7, '2031-03-01', '2031-04-01', 'ne peut pas dépasser 31 jours'],
        ];
    }

    public function testBuildSlotsGroupsTheShiftsOfAJobSharingTheirStartAndEnd(): void
    {
        $slots = (new ShiftOccupancyService())->buildSlots([
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', 11),
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', null),
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', 12),
            self::row('2031-03-03 09:00', 180, 1, 'Accueil', null), // another job
            self::row('2031-03-03 09:00', 90, 2, 'Caisse', null), // same start, another end
            self::row('2031-03-03 06:00', 180, 2, 'Caisse', 13),
        ]);

        $this->assertSame(
            [
                ['2031-03-03 06:00', '09:00', 'Caisse', 1, 0, 100],
                ['2031-03-03 09:00', '12:00', 'Accueil', 1, 1, 0],
                ['2031-03-03 09:00', '10:30', 'Caisse', 1, 1, 0],
                ['2031-03-03 09:00', '12:00', 'Caisse', 3, 1, 67],
            ],
            array_map(static function (array $slot): array {
                return [$slot['start']->format('Y-m-d H:i'), $slot['end']->format('H:i'), $slot['jobName'], $slot['places'], $slot['free'], $slot['rate']];
            }, $slots)
        );
    }

    public function testALockedShiftNobodyHoldsIsNotAFreePlace(): void
    {
        $slots = (new ShiftOccupancyService())->buildSlots([
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', null, true),
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', null),
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', 11, true), // locked once booked: still held
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', 12),
        ]);

        $this->assertCount(1, $slots);
        $this->assertSame(4, $slots[0]['places']);
        $this->assertSame(1, $slots[0]['free']);
        $this->assertSame(75, $slots[0]['rate']);
    }

    public function testSlotsCarryNothingAboutWhoHoldsThem(): void
    {
        $slots = (new ShiftOccupancyService())->buildSlots([self::row('2031-03-03 09:00', 180, 2, 'Caisse', 11)]);

        $this->assertSame(['start', 'end', 'jobId', 'jobName', 'places', 'free', 'rate'], array_keys($slots[0]));
    }

    public function testSlotsByDayShowsTheSlotsWithAFreePlaceByDefault(): void
    {
        $service = new ShiftOccupancyService();
        $slots = $this->someSlots();

        $this->assertSame(
            ['2031-03-03' => ['Caisse'], '2031-03-05' => ['Accueil', 'Caisse']],
            self::jobNamesByDay($service->slotsByDay($slots))
        );
        $this->assertSame(
            ['2031-03-03' => ['Accueil'], '2031-03-04' => ['Caisse']],
            self::jobNamesByDay($service->slotsByDay($slots, ShiftOccupancyService::SHOW_FULL))
        );
        $this->assertSame(
            ['2031-03-03' => ['Accueil', 'Caisse'], '2031-03-04' => ['Caisse'], '2031-03-05' => ['Accueil', 'Caisse']],
            self::jobNamesByDay($service->slotsByDay($slots, ShiftOccupancyService::SHOW_ALL))
        );
    }

    public function testSlotsByDayHidesTheFullDaysAndTheHiddenJobs(): void
    {
        $service = new ShiftOccupancyService();
        $slots = $this->someSlots();

        $this->assertSame(
            ['2031-03-03' => ['Accueil', 'Caisse'], '2031-03-05' => ['Accueil', 'Caisse']],
            self::jobNamesByDay($service->slotsByDay($slots, ShiftOccupancyService::SHOW_ALL, true)),
            'Tuesday has no free place.'
        );
        $this->assertSame(
            ['2031-03-03' => ['Accueil'], '2031-03-05' => ['Accueil']],
            self::jobNamesByDay($service->slotsByDay($slots, ShiftOccupancyService::SHOW_ALL, false, [2])),
            'Job 2 (Caisse) is hidden.'
        );
        $this->assertSame([], $service->slotsByDay($slots, ShiftOccupancyService::SHOW_FULL, true, [1]));
    }

    public function testJobsAreListedByName(): void
    {
        $this->assertSame([1 => 'Accueil', 2 => 'Caisse'], (new ShiftOccupancyService())->jobs($this->someSlots()));
    }

    public function testTotals(): void
    {
        $service = new ShiftOccupancyService();

        $this->assertSame(['places' => 7, 'free' => 4, 'rate' => 43], $service->totals($this->someSlots()));
        $this->assertSame(['places' => 0, 'free' => 0, 'rate' => 0], $service->totals([]));
    }

    public function testWeeklyRatesGroupTheSlotsByWeekCutToThePeriod(): void
    {
        $service = new ShiftOccupancyService();
        $period = $service->resolvePeriod('range', new \DateTimeImmutable('2031-03-01'), 7, new \DateTimeImmutable('2031-03-06'), new \DateTimeImmutable('2031-03-25'));
        $slots = $service->buildSlots([
            // week of the 3rd, cut to Thursday-Sunday: 1 place out of 2 held
            self::row('2031-03-06 09:00', 180, 1, 'Accueil', 11),
            self::row('2031-03-09 09:00', 180, 1, 'Accueil', null),
            // week of the 10th: 2 out of 3
            self::row('2031-03-10 09:00', 180, 1, 'Accueil', 11),
            self::row('2031-03-12 09:00', 180, 1, 'Accueil', 12),
            self::row('2031-03-16 21:00', 180, 1, 'Accueil', null),
            // nothing the week of the 17th; week of the 24th, cut to Monday-Tuesday: nobody
            self::row('2031-03-25 09:00', 180, 1, 'Accueil', null),
        ]);

        $this->assertSame(
            [
                ['2031-03-03', '2031-03-06', '2031-03-09', 4, 2, 1, 50],
                ['2031-03-10', '2031-03-10', '2031-03-16', 7, 3, 1, 67],
                ['2031-03-24', '2031-03-24', '2031-03-25', 2, 1, 1, 0],
            ],
            array_map(static function (array $week): array {
                return [$week['monday']->format('Y-m-d'), $week['first']->format('Y-m-d'), $week['last']->format('Y-m-d'), $week['days'], $week['places'], $week['free'], $week['rate']];
            }, $service->weeklyRates($slots, $period))
        );
    }

    public function testWeeklyRatesOfNoSlot(): void
    {
        $service = new ShiftOccupancyService();

        $this->assertSame([], $service->weeklyRates([], $service->resolvePeriod('day', new \DateTimeImmutable('2031-03-05'))));
    }

    public function testDistributionCountsThePeopleByShiftTime(): void
    {
        $distribution = (new ShiftOccupancyService())->distribution([
            self::row('2031-03-03 09:00', 180, 1, 'Accueil', 11),
            self::row('2031-03-04 09:00', 180, 2, 'Caisse', 11), // 11: 6 hours
            self::row('2031-03-03 09:00', 180, 1, 'Accueil', 12), // 12: 3 hours
            self::row('2031-03-05 09:00', 90, 1, 'Accueil', 13),
            self::row('2031-03-06 09:00', 90, 1, 'Accueil', 13), // 13: 3 hours, in two shifts
            self::row('2031-03-06 09:00', 90, 1, 'Accueil', 14), // 14: 1 hour 30
            self::row('2031-03-06 09:00', 180, 1, 'Accueil', null),
            self::row('2031-03-06 09:00', 180, 1, 'Accueil', null, true),
        ]);

        $this->assertSame(
            ['people' => 4, 'shifts' => 6, 'minutes' => 810, 'buckets' => [90 => 1, 180 => 2, 360 => 1]],
            $distribution
        );
    }

    public function testDistributionOfNobody(): void
    {
        $this->assertSame(
            ['people' => 0, 'shifts' => 0, 'minutes' => 0, 'buckets' => []],
            (new ShiftOccupancyService())->distribution([self::row('2031-03-03 09:00', 180, 1, 'Accueil', null)])
        );
    }

    /**
     * Monday: Accueil full, Caisse 1 free out of 2. Tuesday: Caisse full.
     * Wednesday: Accueil and Caisse empty (Caisse has 2 places).
     *
     * @return list<array{start: \DateTimeInterface, end: \DateTimeInterface, jobId: int, jobName: string, places: int, free: int, rate: int}>
     */
    private function someSlots(): array
    {
        return (new ShiftOccupancyService())->buildSlots([
            self::row('2031-03-03 09:00', 180, 1, 'Accueil', 11),
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', 12),
            self::row('2031-03-03 09:00', 180, 2, 'Caisse', null),
            self::row('2031-03-04 09:00', 180, 2, 'Caisse', 11),
            self::row('2031-03-05 09:00', 180, 1, 'Accueil', null),
            self::row('2031-03-05 09:00', 180, 2, 'Caisse', null),
            self::row('2031-03-05 09:00', 180, 2, 'Caisse', null),
        ]);
    }

    /**
     * A row as ShiftRepository::findOccupancyRows() gives them.
     *
     * @return array{start: \DateTime, end: \DateTime, jobId: int, jobName: string, shifterId: null|int, locked: bool}
     */
    private static function row(string $start, int $minutes, int $jobId, string $jobName, ?int $shifterId, bool $locked = false): array
    {
        return [
            'start' => new \DateTime($start),
            'end' => (new \DateTime($start))->modify(sprintf('+%d minutes', $minutes)),
            'jobId' => $jobId,
            'jobName' => $jobName,
            'shifterId' => $shifterId,
            'locked' => $locked,
        ];
    }

    /**
     * @param array<string, list<array{jobName: string}>> $days
     *
     * @return array<string, string[]>
     */
    private static function jobNamesByDay(array $days): array
    {
        return array_map(static function (array $slots): array {
            return array_column($slots, 'jobName');
        }, $days);
    }
}
