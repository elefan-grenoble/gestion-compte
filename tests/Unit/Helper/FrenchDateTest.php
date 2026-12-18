<?php

namespace App\Tests\Unit\Helper;

use App\Helper\FrenchDate;
use PHPUnit\Framework\TestCase;

/**
 * French dates must not depend on strftime() (deprecated since PHP 8.1) nor on
 * the locale of the process: no test here calls setlocale().
 *
 * @internal
 */
class FrenchDateTest extends TestCase
{
    public function testWritesTheDayAndTheMonthInFrench(): void
    {
        $this->assertSame('mercredi 29 juin 2022', FrenchDate::format(new \DateTime('2022-06-29 09:30'), 'l j F Y'));
    }

    public function testDoesNotPadTheDayNorTheHour(): void
    {
        $this->assertSame('vendredi 1 mars 2024 à 9h05', FrenchDate::format(new \DateTime('2024-03-01 09:05'), 'l j F Y à G\hi'));
    }

    public function testKnowsTheSevenDays(): void
    {
        $days = [];
        // 2024-01-01 is a Monday
        for ($date = new \DateTimeImmutable('2024-01-01'); count($days) < 7; $date = $date->modify('+1 day')) {
            $days[] = FrenchDate::format($date, 'l');
        }

        $this->assertSame(['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'], $days);
    }

    public function testKnowsTheTwelveMonths(): void
    {
        $months = [];
        for ($month = 1; $month <= 12; ++$month) {
            $months[] = FrenchDate::format(new \DateTimeImmutable(sprintf('2024-%02d-15', $month)), 'F');
        }

        $this->assertSame(
            ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
            $months
        );
    }

    public function testKeepsTheOtherFormatCharactersAndTheEscapedOnes(): void
    {
        $date = new \DateTime('2024-07-22 14:00');

        $this->assertSame('22/07/2024 14h00', FrenchDate::format($date, 'd/m/Y G\hi'));
        $this->assertSame('le lundi', FrenchDate::format($date, '\l\e l'));
        $this->assertSame('F : juillet', FrenchDate::format($date, '\F : F'));
    }

    public function testWritesTheDateInTheDefaultTimezoneLikeStrftimeDid(): void
    {
        $default = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');

        try {
            // 23:30 UTC on Wednesday 31 January is 00:30 on Thursday 1 February in Paris
            $date = new \DateTimeImmutable('2024-01-31 23:30', new \DateTimeZone('UTC'));

            $this->assertSame('jeudi 1 février à 0h30', FrenchDate::format($date, 'l j F à G\hi'));
        } finally {
            date_default_timezone_set($default);
        }
    }

    /**
     * @dataProvider dayNameProvider
     */
    public function testDayNameCountsTheDaysFromMonday(int $dayOfWeek, string $expected): void
    {
        $this->assertSame($expected, FrenchDate::dayName($dayOfWeek));
    }

    public function dayNameProvider(): array
    {
        return [
            'Monday' => [0, 'lundi'],
            'Wednesday' => [2, 'mercredi'],
            'Sunday' => [6, 'dimanche'],
            'a week later' => [7, 'lundi'],
            'the day before' => [-1, 'dimanche'],
        ];
    }
}
