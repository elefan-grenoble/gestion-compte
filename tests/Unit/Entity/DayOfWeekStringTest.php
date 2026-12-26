<?php

namespace App\Tests\Unit\Entity;

use App\Entity\OpeningHour;
use App\Entity\Period;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class DayOfWeekStringTest extends TestCase
{
    /**
     * @dataProvider dayProvider
     */
    public function testAPeriodNamesItsDayInFrench(int $dayOfWeek, string $expected): void
    {
        $period = new Period();
        $period->setDayOfWeek($dayOfWeek);

        $this->assertSame($expected, $period->getDayOfWeekString());
    }

    /**
     * @dataProvider dayProvider
     */
    public function testAnOpeningHourNamesItsDayInFrench(int $dayOfWeek, string $expected): void
    {
        $openingHour = new OpeningHour();
        $openingHour->setDayOfWeek($dayOfWeek);

        $this->assertSame($expected, $openingHour->getDayOfWeekString());
    }

    public function dayProvider(): array
    {
        return [
            'Monday' => [0, 'lundi'],
            'Thursday' => [3, 'jeudi'],
            'Sunday' => [6, 'dimanche'],
        ];
    }
}
