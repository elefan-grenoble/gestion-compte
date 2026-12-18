<?php

namespace App\Tests\Unit\Service;

use App\Service\WeekCycleService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Week of the ABCD cycle of a date. 2026 has 53 ISO weeks: with the ISO week
 * number, week 53 (Monday 2026-12-28) and week 1 (Monday 2027-01-04) are both
 * week A. From WEEK_CYCLE_REFERENCE_MONDAY on, weeks are counted continuously.
 *
 * @internal
 *
 * @covers \App\Service\WeekCycleService
 */
class WeekCycleServiceTest extends TestCase
{
    /**
     * @dataProvider withoutReferenceProvider
     */
    public function testWithoutReferenceTheWeekIsTheIsoWeekNumberModuloFour(string $date, int $index): void
    {
        $this->assertSame($index, (new WeekCycleService())->getWeekCycleIndex(new \DateTime($date)));
        $this->assertSame($index, (new WeekCycleService(''))->getWeekCycleIndex(new \DateTime($date)));
        $this->assertSame($index, (new WeekCycleService(null))->getWeekCycleIndex(new \DateTime($date)));
    }

    public function withoutReferenceProvider(): array
    {
        return [
            'week 1 of 2026' => ['2025-12-29', 0],
            'week 2 of 2026' => ['2026-01-05', 1],
            'week 52 of 2026' => ['2026-12-21', 3],
            'week 53 of 2026' => ['2026-12-28', 0],
            'week 1 of 2027, week A again' => ['2027-01-04', 0],
            'week 2 of 2027' => ['2027-01-11', 1],
        ];
    }

    /**
     * @dataProvider referenceBeforeTheDoubleWeekAProvider
     */
    public function testAReferenceOnTheMondayOfWeek53AvoidsTwoWeeksAInARow(string $date, int $index): void
    {
        $service = new WeekCycleService('2026-12-28');

        $this->assertSame($index, $service->getWeekCycleIndex(new \DateTime($date)));
    }

    public function referenceBeforeTheDoubleWeekAProvider(): array
    {
        return [
            'before the reference: ISO formula' => ['2026-12-21', 3],
            'the reference' => ['2026-12-28', 0],
            'week 1 of 2027' => ['2027-01-04', 1],
            'week 2 of 2027' => ['2027-01-11', 2],
            'week 3 of 2027' => ['2027-01-18', 3],
            'week 4 of 2027' => ['2027-01-25', 0],
        ];
    }

    /**
     * @dataProvider referenceAfterTheDoubleWeekAProvider
     */
    public function testAReferenceOnTheSecondWeekAKeepsTheWeeksAlreadyLived(string $date, int $index): void
    {
        $service = new WeekCycleService('2027-01-04');

        $this->assertSame($index, $service->getWeekCycleIndex(new \DateTime($date)));
    }

    public function referenceAfterTheDoubleWeekAProvider(): array
    {
        return [
            'week 53 of 2026: ISO formula' => ['2026-12-28', 0],
            'the reference' => ['2027-01-04', 0],
            'week 2 of 2027' => ['2027-01-11', 1],
        ];
    }

    public function testFromTheReferenceOnTheWeeksFollowEachOtherWithoutBreakAcross2032(): void
    {
        // 2032 has 53 ISO weeks too.
        $service = new WeekCycleService('2026-12-28');
        $monday = new \DateTimeImmutable('2026-12-28');
        $previous = null;

        for ($week = 0; $monday < new \DateTimeImmutable('2034-01-01'); ++$week, $monday = $monday->modify('+7 days')) {
            $index = $service->getWeekCycleIndex($monday);
            $this->assertSame($week % 4, $index, $monday->format('Y-m-d'));
            if (null !== $previous) {
                $this->assertSame(($previous + 1) % 4, $index, $monday->format('Y-m-d') . ' follows the previous week');
            }
            $previous = $index;
        }

        // 313 weeks after the reference: week B, then week C, where the ISO formula gives A twice.
        $this->assertSame('B', $service->getWeekCycleLetter(new \DateTime('2032-12-27')), 'week 53 of 2032');
        $this->assertSame('C', $service->getWeekCycleLetter(new \DateTime('2033-01-03')), 'week 1 of 2033');
    }

    public function testAReferenceOnAWeek1ChangesNothingUntilTheNextYearOf53Weeks(): void
    {
        // The shifts are generated in advance: such a reference can be set without touching them.
        $iso = new WeekCycleService();
        $service = new WeekCycleService('2027-01-04');

        for ($monday = new \DateTimeImmutable('2027-01-04'); $monday < new \DateTimeImmutable('2033-01-03'); $monday = $monday->modify('+7 days')) {
            $this->assertSame($iso->getWeekCycleIndex($monday), $service->getWeekCycleIndex($monday), $monday->format('Y-m-d'));
        }

        // Week 53 of 2032 is A in both; the following week 1 is B instead of A again.
        $this->assertSame('A', $service->getWeekCycleLetter(new \DateTime('2032-12-27')));
        $this->assertSame('B', $service->getWeekCycleLetter(new \DateTime('2033-01-03')));
        $this->assertSame('A', $iso->getWeekCycleLetter(new \DateTime('2033-01-03')));
    }

    /**
     * @dataProvider daysOfTheWeekOf20270104Provider
     */
    public function testEveryDayOfAWeekHasTheWeekOfItsMonday(string $date, string $timezone): void
    {
        $service = new WeekCycleService('2026-12-28');

        $this->assertSame(1, $service->getWeekCycleIndex(new \DateTime($date, new \DateTimeZone($timezone))));
        $this->assertSame('B', $service->getWeekCycleLetter(new \DateTimeImmutable($date, new \DateTimeZone($timezone))));
    }

    public function daysOfTheWeekOf20270104Provider(): array
    {
        return [
            'Monday 00:00' => ['2027-01-04 00:00:00', 'Europe/Paris'],
            'Wednesday' => ['2027-01-06 14:30:00', 'Europe/Paris'],
            'Sunday 23:59' => ['2027-01-10 23:59:59', 'Europe/Paris'],
            'Sunday 23:59, other timezone' => ['2027-01-10 23:59:59', 'Pacific/Auckland'],
        ];
    }

    public function testTheWeeksAreCountedOnTheCalendarAcrossDaylightSavingTime(): void
    {
        // Summer time starts on 2027-03-28 in Paris: a week of 167 hours.
        $service = new WeekCycleService('2026-12-28');
        $paris = new \DateTimeZone('Europe/Paris');

        // 12 then 13 weeks after the reference.
        $this->assertSame(0, $service->getWeekCycleIndex(new \DateTime('2027-03-22 00:00:00', $paris)));
        $this->assertSame(1, $service->getWeekCycleIndex(new \DateTime('2027-03-29 00:00:00', $paris)));
        $this->assertSame(1, $service->getWeekCycleIndex(new \DateTime('2027-04-04 23:59:59', $paris)));
    }

    public function testLetters(): void
    {
        $service = new WeekCycleService('2026-12-28');

        $this->assertSame('A', $service->getWeekCycleLetter(new \DateTime('2026-12-28')));
        $this->assertSame('B', $service->getWeekCycleLetter(new \DateTime('2027-01-04')));
        $this->assertSame('C', $service->getWeekCycleLetter(new \DateTime('2027-01-11')));
        $this->assertSame('D', $service->getWeekCycleLetter(new \DateTime('2027-01-18')));
    }

    /**
     * @dataProvider mondayOfWeekAProvider
     */
    public function testTheCycleStartsOnTheMondayOfItsWeekA(string $reference, string $date, string $mondayOfWeekA): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $monday = (new WeekCycleService($reference))->getMondayOfWeekA(new \DateTime($date, $paris));

        $this->assertSame($mondayOfWeekA . ' 00:00:00', $monday->format('Y-m-d H:i:s'));
        $this->assertSame('Europe/Paris', $monday->getTimezone()->getName());
    }

    public function mondayOfWeekAProvider(): array
    {
        return [
            'without reference, week 1 of 2027' => ['', '2027-01-06 10:00', '2027-01-04'],
            'reference 2026-12-28, week B' => ['2026-12-28', '2027-01-06 10:00', '2026-12-28'],
            'reference 2026-12-28, week D' => ['2026-12-28', '2027-01-24 23:59', '2026-12-28'],
            'reference 2026-12-28, next cycle' => ['2026-12-28', '2027-01-25 00:00', '2027-01-25'],
            'reference 2027-01-04, week 53 of 2026' => ['2027-01-04', '2026-12-31 10:00', '2026-12-28'],
            'reference 2027-01-04, week A' => ['2027-01-04', '2027-01-06 10:00', '2027-01-04'],
        ];
    }

    /**
     * @dataProvider invalidReferenceProvider
     */
    public function testAnInvalidReferenceIsIgnoredWithAWarning(string $reference): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('WEEK_CYCLE_REFERENCE_MONDAY'));

        $service = new WeekCycleService($reference, $logger);

        $this->assertNull($service->getReferenceMonday());
        $this->assertSame(0, $service->getWeekCycleIndex(new \DateTime('2027-01-04')), 'ISO formula');
    }

    public function invalidReferenceProvider(): array
    {
        return [
            'a Tuesday' => ['2026-12-29'],
            'a Sunday' => ['2027-01-03'],
            'not a date' => ['next monday'],
            'another format' => ['28/12/2026'],
            'a day that does not exist' => ['2027-02-29'],
        ];
    }

    public function testAValidReferenceIsKept(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $service = new WeekCycleService(' 2026-12-28 ', $logger);

        $this->assertSame('2026-12-28', $service->getReferenceMonday()->format('Y-m-d'));
    }

    /**
     * A shift exemption covers whole cycles: it starts on the Monday of a
     * week A and ends on the Sunday of a week D.
     *
     * @dataProvider daysOfCycleWeekProvider
     *
     * @param string[] $firstDays
     * @param string[] $lastDays
     */
    public function testTheFirstAndTheLastDaysOfTheComingCyclesAreListed(string $reference, array $firstDays, array $lastDays): void
    {
        $service = new WeekCycleService($reference);
        // A Wednesday: the days of its own week are listed too.
        $from = new \DateTimeImmutable('2026-12-23');

        $this->assertSame($firstDays, $service->getDaysOfCycleWeek(0, 1, $from, 12));
        $this->assertSame($lastDays, $service->getDaysOfCycleWeek(3, 7, $from, 12));
    }

    public function daysOfCycleWeekProvider(): array
    {
        return [
            'without reference, weeks 53 and 1 both start a cycle' => [
                '',
                ['2026-12-28', '2027-01-04', '2027-02-01', '2027-03-01'],
                ['2026-12-27', '2027-01-31', '2027-02-28'],
            ],
            'reference 2026-12-28, a cycle every four weeks' => [
                '2026-12-28',
                ['2026-12-28', '2027-01-25', '2027-02-22'],
                ['2026-12-27', '2027-01-24', '2027-02-21'],
            ],
        ];
    }

    public function testNoWeekLookedAtListsNoDay(): void
    {
        $this->assertSame([], (new WeekCycleService())->getDaysOfCycleWeek(0, 1, new \DateTimeImmutable('2026-12-23'), 0));
    }
}
