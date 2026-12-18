<?php

namespace App\Helper;

/**
 * French dates without strftime() (deprecated since PHP 8.1), the intl
 * extension or the locales of the system.
 */
final class FrenchDate
{
    /** Indexed like Period::dayOfWeek and OpeningHour::dayOfWeek: 0 = Monday. */
    private const DAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /**
     * Same as DateTimeInterface::format(), but "l" (day) and "F" (month) are
     * written in French: format($date, 'l j F Y') gives "mercredi 29 juin 2022".
     *
     * Like strftime() did, the date is written in the default timezone.
     */
    public static function format(\DateTimeInterface $date, string $format): string
    {
        $date = (new \DateTimeImmutable('@' . $date->getTimestamp()))->setTimezone(new \DateTimeZone(date_default_timezone_get()));

        $frenchFormat = '';
        $length = strlen($format);
        for ($i = 0; $i < $length; ++$i) {
            $character = $format[$i];
            if ($character === '\\') {
                // an escaped character is kept as it is, with its backslash
                $frenchFormat .= substr($format, $i, 2);
                ++$i;
            } elseif ($character === 'l') {
                $frenchFormat .= self::escape(self::DAYS[(int) $date->format('N') - 1]);
            } elseif ($character === 'F') {
                $frenchFormat .= self::escape(self::MONTHS[(int) $date->format('n') - 1]);
            } else {
                $frenchFormat .= $character;
            }
        }

        return $date->format($frenchFormat);
    }

    /**
     * Name of the day that is $dayOfWeek days after Monday: 0 gives "lundi", 6 gives "dimanche".
     */
    public static function dayName(int $dayOfWeek): string
    {
        return self::DAYS[($dayOfWeek % 7 + 7) % 7];
    }

    /**
     * Escapes the letters of a text so that DateTimeInterface::format() writes it as it is.
     */
    private static function escape(string $text): string
    {
        return preg_replace('/[A-Za-z]/', '\\\$0', $text);
    }
}
