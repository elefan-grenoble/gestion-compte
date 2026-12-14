<?php

namespace App\Tests\Unit\Twig;

use App\Service\WeekCycleService;
use App\Twig\Extension\WeekCycleExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

/**
 * The admin planning starts a new week title on each calendar week, even
 * when two weeks in a row have the same week of the cycle (weeks 53 and 1
 * without WEEK_CYCLE_REFERENCE_MONDAY, or around a reference Monday).
 *
 * @internal
 *
 * @coversNothing
 */
class PlanningWeekTitlesTest extends TestCase
{
    /**
     * @dataProvider referenceProvider
     */
    public function testEachCalendarWeekHasItsTitle(string $reference, array $titles): void
    {
        $twig = new Environment(new ChainLoader([
            // The day cards are not the subject here.
            new ArrayLoader(['booking/_partial/lines.html.twig' => '']),
            new FilesystemLoader(dirname(__DIR__, 3) . '/templates'),
        ]));
        $twig->addExtension(new WeekCycleExtension(new WeekCycleService($reference)));
        $twig->addFilter(new TwigFilter('date_fr_long', static function (\DateTimeInterface $date) {
            return $date->format('Y-m-d');
        }));

        $html = $twig->render('admin/booking/_partial/bucket_calendar.html.twig', [
            'cycle_type' => 'abcd',
            'bucketsByDay' => array_map(static function (string $day) {
                $shift = ['start' => new \DateTime($day . ' 09:00'), 'end' => new \DateTime($day . ' 12:00')];

                return ['job' => [$shift]];
            }, ['2026-12-28', '2026-12-30', '2027-01-04', '2027-01-11']),
        ]);

        preg_match_all('/Semaine #\d+\s*\(\w\)/', $html, $matches);
        $this->assertSame($titles, array_map(static function (string $title) {
            return preg_replace('/\s+/', ' ', $title);
        }, $matches[0]));
    }

    public function referenceProvider(): array
    {
        return [
            'without reference: weeks 53 and 1 are both A' => ['', ['Semaine #53 (A)', 'Semaine #01 (A)', 'Semaine #02 (B)']],
            'reference 2027-01-04' => ['2027-01-04', ['Semaine #53 (A)', 'Semaine #01 (A)', 'Semaine #02 (B)']],
            'reference 2026-12-28' => ['2026-12-28', ['Semaine #53 (A)', 'Semaine #01 (B)', 'Semaine #02 (C)']],
        ];
    }
}
