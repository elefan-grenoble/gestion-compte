<?php

namespace App\Service;

use App\Entity\Period;
use Psr\Log\LoggerInterface;

/**
 * Week of the ABCD cycle (CYCLE_TYPE=abcd) a date falls in: the only place
 * where it is computed.
 *
 * Historically the week was (ISO week number - 1) % 4. A year has 52 ISO
 * weeks most of the time, a multiple of 4, but some years have 53 (2015,
 * 2020, 2026, 2032...): week 53 and the following week 1 are then both week
 * A, the cycle breaks.
 *
 * With WEEK_CYCLE_REFERENCE_MONDAY (a Monday of week A) the weeks are counted
 * continuously from that Monday on, whatever the year. Before that Monday,
 * or without it, the historical formula is kept so that past schedules are
 * displayed as they were.
 */
class WeekCycleService
{
    /** @var null|\DateTimeImmutable Monday of week A, 00:00 UTC */
    private $referenceMonday;

    /**
     * @param null|string $referenceMonday WEEK_CYCLE_REFERENCE_MONDAY: a Monday of week A (Y-m-d), or empty
     */
    public function __construct(?string $referenceMonday = '', ?LoggerInterface $logger = null)
    {
        $referenceMonday = trim((string) $referenceMonday);
        if ('' === $referenceMonday) {
            return;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $referenceMonday, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $referenceMonday || '1' !== $date->format('N')) {
            // Never break the site for a configuration mistake: the historical formula keeps working.
            if ($logger) {
                $logger->warning('WEEK_CYCLE_REFERENCE_MONDAY is ignored: "{value}" is not a Monday in the Y-m-d format. The week of the ABCD cycle falls back to the ISO week number.', ['value' => $referenceMonday]);
            }

            return;
        }

        $this->referenceMonday = $date;
    }

    /**
     * The Monday of week A the weeks are counted from, or null when the
     * historical formula is used for every date.
     */
    public function getReferenceMonday(): ?\DateTimeImmutable
    {
        return $this->referenceMonday;
    }

    /**
     * Week of the cycle of the date: 0 for week A through 3 for week D.
     */
    public function getWeekCycleIndex(\DateTimeInterface $date): int
    {
        $monday = self::mondayOf($date);

        if (null === $this->referenceMonday || $monday < $this->referenceMonday) {
            return ((int) $monday->format('W') - 1) % 4;
        }

        $weeks = intdiv((int) $this->referenceMonday->diff($monday)->days, 7);

        return $weeks % 4;
    }

    /**
     * Week of the cycle of the date: "A" through "D".
     */
    public function getWeekCycleLetter(\DateTimeInterface $date): string
    {
        return Period::WEEK_CYCLE[$this->getWeekCycleIndex($date)];
    }

    /**
     * Monday (00:00) of week A of the cycle the date belongs to, in the
     * timezone of the date.
     */
    public function getMondayOfWeekA(\DateTimeInterface $date): \DateTimeImmutable
    {
        $monday = \DateTimeImmutable::createFromFormat('!Y-m-d', $date->format('Y-m-d'), $date->getTimezone());
        $monday = $monday->modify('-' . ((int) $date->format('N') - 1) . ' days');

        return $monday->modify('-' . (7 * $this->getWeekCycleIndex($date)) . ' days');
    }

    /**
     * The days that are a given weekday of a given week of the cycle, from
     * the week of $from on: every Monday of a week A (the first day of a
     * cycle), every Sunday of a week D (its last day)...
     *
     * @param int $weekIndex  0 for week A through 3 for week D
     * @param int $isoWeekday 1 for Monday through 7 for Sunday
     * @param int $weeks      how many weeks are looked at, the week of $from included
     *
     * @return string[] the days (Y-m-d), in order
     */
    public function getDaysOfCycleWeek(int $weekIndex, int $isoWeekday, \DateTimeInterface $from, int $weeks): array
    {
        $days = [];
        $monday = self::mondayOf($from);
        for ($i = 0; $i < $weeks; ++$i) {
            if ($this->getWeekCycleIndex($monday) === $weekIndex) {
                $days[] = $monday->modify('+' . ($isoWeekday - 1) . ' days')->format('Y-m-d');
            }
            $monday = $monday->modify('+7 days');
        }

        return $days;
    }

    /**
     * Monday of the week of the date, as a calendar day (00:00 UTC): days are
     * counted on the calendar, whatever the timezone and the daylight saving
     * time of the date.
     */
    private static function mondayOf(\DateTimeInterface $date): \DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date->format('Y-m-d'), new \DateTimeZone('UTC'));

        return $day->modify('-' . ((int) $date->format('N') - 1) . ' days');
    }
}
