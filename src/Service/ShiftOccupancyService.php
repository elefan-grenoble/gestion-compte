<?php

namespace App\Service;

/**
 * Occupancy of the shifts over a period: slots (same start, end and job), rate
 * by week, and how the shift time is spread among the members.
 *
 * Pure functions: no database, no clock. The rows come from
 * ShiftRepository::findOccupancyRows(), which only gives the id of the
 * shifter: nothing here can name a member.
 *
 * @phpstan-type Period array{kind: string, label: string, start: \DateTimeImmutable, end: \DateTimeImmutable, days: int}
 * @phpstan-type Row array{start: \DateTimeInterface, end: \DateTimeInterface, jobId: int, jobName: string, shifterId: null|int, locked: bool}
 * @phpstan-type Slot array{start: \DateTimeInterface, end: \DateTimeInterface, jobId: int, jobName: string, places: int, free: int, rate: int}
 * @phpstan-type Week array{monday: \DateTimeImmutable, first: \DateTimeImmutable, last: \DateTimeImmutable, days: int, places: int, free: int, rate: int}
 * @phpstan-type Distribution array{people: int, shifts: int, minutes: int, buckets: array<int, int>}
 */
class ShiftOccupancyService
{
    public const PERIOD_DAY = 'day';
    public const PERIOD_REST_OF_WEEK = 'rest_of_week';
    public const PERIOD_NEXT_WEEK = 'next_week';
    public const PERIOD_FORTNIGHT = 'fortnight';
    public const PERIOD_DAYS = 'days';
    public const PERIOD_RANGE = 'range';

    /** Longest period, in days: keeps the query and the page small. */
    public const MAX_DAYS = 31;

    public const DEFAULT_DAYS = 7;

    public const SHOW_INCOMPLETE = 'incomplete';
    public const SHOW_FULL = 'full';
    public const SHOW_ALL = 'all';

    private const LABELS = [
        self::PERIOD_DAY => 'Dans la journée',
        self::PERIOD_REST_OF_WEEK => 'Jusqu\'à la fin de la semaine',
        self::PERIOD_NEXT_WEEK => 'Semaine prochaine',
        self::PERIOD_FORTNIGHT => 'Quinzaine à venir',
        self::PERIOD_DAYS => 'Prochains jours',
        self::PERIOD_RANGE => 'Période choisie',
    ];

    /**
     * The first and last day (both included) of the period asked for.
     *
     * "The N next days" start tomorrow; weeks run from Monday to Sunday.
     *
     * @param \DateTimeInterface      $today any time of the current day
     * @param int                     $days  for PERIOD_DAYS
     * @param null|\DateTimeInterface $start first day, for PERIOD_RANGE
     * @param null|\DateTimeInterface $end   last day, for PERIOD_RANGE
     *
     * @return Period
     *
     * @throws \InvalidArgumentException with a message meant for the member, when the period is not valid
     */
    public function resolvePeriod(string $kind, \DateTimeInterface $today, int $days = self::DEFAULT_DAYS, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array
    {
        if (!isset(self::LABELS[$kind])) {
            throw new \InvalidArgumentException('Période inconnue.');
        }

        $today = self::day($today);
        $weekday = (int) $today->format('N'); // 1 (Monday) to 7 (Sunday)
        $nextMonday = $today->modify(sprintf('+%d days', 8 - $weekday));
        $label = self::LABELS[$kind];

        switch ($kind) {
            case self::PERIOD_DAY:
                $first = $last = $today;

                break;

            case self::PERIOD_REST_OF_WEEK:
                if (7 === $weekday) {
                    throw new \InvalidArgumentException('Il ne reste plus de jour dans cette semaine.');
                }
                $first = $today->modify('+1 day');
                $last = $nextMonday->modify('-1 day');

                break;

            case self::PERIOD_NEXT_WEEK:
                $first = $nextMonday;
                $last = $nextMonday->modify('+6 days');

                break;

            case self::PERIOD_FORTNIGHT:
                $first = $nextMonday;
                $last = $nextMonday->modify('+13 days');

                break;

            case self::PERIOD_DAYS:
                if ($days < 1 || $days > self::MAX_DAYS) {
                    throw new \InvalidArgumentException(sprintf('Le nombre de jours doit être compris entre 1 et %d.', self::MAX_DAYS));
                }
                $first = $today->modify('+1 day');
                $last = $today->modify(sprintf('+%d days', $days));
                $label = $days > 1 ? sprintf('%d prochains jours', $days) : 'Demain';

                break;

            default:
                if (null === $start || null === $end) {
                    throw new \InvalidArgumentException('Indique le premier et le dernier jour de la période.');
                }
                $first = self::day($start);
                $last = self::day($end);
                if ($last < $first) {
                    throw new \InvalidArgumentException('Le dernier jour précède le premier.');
                }
        }

        $length = self::daysBetween($first, $last) + 1;
        if ($length > self::MAX_DAYS) {
            throw new \InvalidArgumentException(sprintf('La période ne peut pas dépasser %d jours.', self::MAX_DAYS));
        }

        return ['kind' => $kind, 'label' => $label, 'start' => $first, 'end' => $last, 'days' => $length];
    }

    /**
     * Groups the shifts in slots: the shifts of one job sharing their start
     * and end. A shift nobody holds is a free place, unless it is locked.
     *
     * @param iterable<Row> $rows
     *
     * @return list<Slot> sorted by start, then job name
     */
    public function buildSlots(iterable $rows): array
    {
        $slots = [];
        foreach ($rows as $row) {
            $key = sprintf('%d-%d-%d', $row['start']->getTimestamp(), $row['end']->getTimestamp(), $row['jobId']);
            if (!isset($slots[$key])) {
                $slots[$key] = [
                    'start' => $row['start'],
                    'end' => $row['end'],
                    'jobId' => $row['jobId'],
                    'jobName' => $row['jobName'],
                    'places' => 0,
                    'free' => 0,
                    'rate' => 0,
                ];
            }
            ++$slots[$key]['places'];
            if (null === $row['shifterId'] && !$row['locked']) {
                ++$slots[$key]['free'];
            }
        }

        $slots = array_values($slots);
        foreach ($slots as &$slot) {
            $slot['rate'] = self::rate($slot['places'], $slot['free']);
        }
        unset($slot);

        usort($slots, static function (array $a, array $b): int {
            return [$a['start']->getTimestamp(), $a['jobName'], $a['end']->getTimestamp(), $a['jobId']]
                <=> [$b['start']->getTimestamp(), $b['jobName'], $b['end']->getTimestamp(), $b['jobId']];
        });

        return $slots;
    }

    /**
     * The slots to list, day by day.
     *
     * @param list<Slot> $slots        as buildSlots() returns them
     * @param string     $show         SHOW_INCOMPLETE (slots with a free place), SHOW_FULL or SHOW_ALL
     * @param bool       $hideFullDays leave out the days without any free place, hidden jobs included
     * @param int[]      $hiddenJobIds jobs to leave out
     *
     * @return array<string, list<Slot>> day (Y-m-d) => its slots, in the order of the slots
     */
    public function slotsByDay(array $slots, string $show = self::SHOW_INCOMPLETE, bool $hideFullDays = false, array $hiddenJobIds = []): array
    {
        $openDays = [];
        foreach ($slots as $slot) {
            if ($slot['free'] > 0) {
                $openDays[$slot['start']->format('Y-m-d')] = true;
            }
        }

        $days = [];
        foreach ($slots as $slot) {
            $day = $slot['start']->format('Y-m-d');
            if (self::SHOW_INCOMPLETE === $show && 0 === $slot['free']) {
                continue;
            }
            if (self::SHOW_FULL === $show && $slot['free'] > 0) {
                continue;
            }
            if (in_array($slot['jobId'], $hiddenJobIds, true)) {
                continue;
            }
            if ($hideFullDays && !isset($openDays[$day])) {
                continue;
            }
            $days[$day][] = $slot;
        }

        return $days;
    }

    /**
     * The jobs of the slots, for the filter.
     *
     * @param list<Slot> $slots
     *
     * @return array<int, string> job id => name, sorted by name
     */
    public function jobs(array $slots): array
    {
        $jobs = [];
        foreach ($slots as $slot) {
            $jobs[$slot['jobId']] = $slot['jobName'];
        }
        asort($jobs, SORT_NATURAL | SORT_FLAG_CASE);

        return $jobs;
    }

    /**
     * Places and free places of the slots.
     *
     * @param list<Slot> $slots
     *
     * @return array{places: int, free: int, rate: int}
     */
    public function totals(array $slots): array
    {
        $places = array_sum(array_column($slots, 'places'));
        $free = array_sum(array_column($slots, 'free'));

        return ['places' => $places, 'free' => $free, 'rate' => self::rate($places, $free)];
    }

    /**
     * Occupancy rate by week (Monday to Sunday); weeks without any slot are
     * left out. The first and last weeks are cut to the period.
     *
     * @param list<Slot> $slots
     * @param Period     $period
     *
     * @return list<Week> sorted by date
     */
    public function weeklyRates(array $slots, array $period): array
    {
        $places = [];
        $free = [];
        foreach ($slots as $slot) {
            $day = self::day($slot['start']);
            $monday = $day->modify(sprintf('-%d days', (int) $day->format('N') - 1))->format('Y-m-d');
            $places[$monday] = ($places[$monday] ?? 0) + $slot['places'];
            $free[$monday] = ($free[$monday] ?? 0) + $slot['free'];
        }
        ksort($places);

        $weeks = [];
        foreach ($places as $key => $total) {
            $monday = new \DateTimeImmutable($key);
            $first = max($monday, $period['start']);
            $last = min($monday->modify('+6 days'), $period['end']);
            $weeks[] = [
                'monday' => $monday,
                'first' => $first,
                'last' => $last,
                'days' => self::daysBetween($first, $last) + 1,
                'places' => $total,
                'free' => $free[$key],
                'rate' => self::rate($total, $free[$key]),
            ];
        }

        return $weeks;
    }

    /**
     * How many people do how much shift time over the rows.
     *
     * @param iterable<Row> $rows
     *
     * @return Distribution buckets: minutes of shift => number of people doing that much, by increasing time
     */
    public function distribution(iterable $rows): array
    {
        $minutesByShifter = [];
        $shifts = 0;
        foreach ($rows as $row) {
            if (null === $row['shifterId']) {
                continue;
            }
            ++$shifts;
            $minutes = intdiv($row['end']->getTimestamp() - $row['start']->getTimestamp(), 60);
            $minutesByShifter[$row['shifterId']] = ($minutesByShifter[$row['shifterId']] ?? 0) + $minutes;
        }

        $buckets = array_count_values($minutesByShifter);
        ksort($buckets);

        return [
            'people' => count($minutesByShifter),
            'shifts' => $shifts,
            'minutes' => array_sum($minutesByShifter),
            'buckets' => $buckets,
        ];
    }

    /**
     * Share of the places that are not free, in percent.
     */
    private static function rate(int $places, int $free): int
    {
        if (0 === $places || $free >= $places) {
            return 0;
        }

        return (int) round(($places - $free) * 100 / $places);
    }

    private static function day(\DateTimeInterface $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d'));
    }

    private static function daysBetween(\DateTimeImmutable $first, \DateTimeImmutable $last): int
    {
        return (int) $first->diff($last)->format('%r%a');
    }
}
