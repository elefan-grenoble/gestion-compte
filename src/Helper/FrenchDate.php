<?php

namespace App\Helper;

/**
 * French dates with the intl extension (IntlDateFormatter), in place of
 * strftime() (deprecated since PHP 8.1): they do not depend on the locales
 * installed on the system nor on setlocale().
 */
final class FrenchDate
{
    private const LOCALE = 'fr_FR';

    /**
     * Writes the date with an ICU pattern, the day and the month in French:
     * format($date, "EEEE d MMMM y 'à' H'h'mm") gives "mercredi 29 juin 2022 à 9h30".
     *
     * Like strftime() did, the date is written in the default timezone.
     *
     * @param string $pattern see https://unicode-org.github.io/icu/userguide/format_parse/datetime/#date-field-symbol-table
     */
    public static function format(\DateTimeInterface $date, string $pattern): string
    {
        $formatter = new \IntlDateFormatter(
            self::LOCALE,
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            date_default_timezone_get(),
            \IntlDateFormatter::GREGORIAN,
            $pattern
        );

        $formatted = $formatter->format($date->getTimestamp());
        if (false === $formatted) {
            throw new \RuntimeException(sprintf('The date cannot be written with the pattern "%s": %s', $pattern, $formatter->getErrorMessage()));
        }

        return $formatted;
    }

    /**
     * Name of the day that is $dayOfWeek days after Monday: 0 gives "lundi", 6 gives "dimanche".
     */
    public static function dayName(int $dayOfWeek): string
    {
        // 2024-01-01 is a Monday; at noon in the default timezone, the one the date is written in.
        $monday = new \DateTimeImmutable('2024-01-01 12:00', new \DateTimeZone(date_default_timezone_get()));

        return self::format($monday->modify(sprintf('%+d days', ($dayOfWeek % 7 + 7) % 7)), 'EEEE');
    }
}
