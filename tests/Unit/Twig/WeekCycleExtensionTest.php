<?php

namespace App\Tests\Unit\Twig;

use App\Service\WeekCycleService;
use App\Twig\Extension\WeekCycleExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The planning shows, next to the ISO week number, the week of the ABCD
 * cycle the shifts were generated for.
 *
 * @internal
 *
 * @covers \App\Twig\Extension\WeekCycleExtension
 */
class WeekCycleExtensionTest extends TestCase
{
    /**
     * @dataProvider weekTitleProvider
     */
    public function testTheWeekTitleShowsTheIsoWeekNumberAndTheWeekOfTheCycle(string $reference, string $monday, string $title): void
    {
        $service = new WeekCycleService($reference);
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 3) . '/templates'), ['strict_variables' => true]);
        $twig->addExtension(new WeekCycleExtension($service));
        $start = new \DateTime($monday . ' 09:00');

        $html = $twig->render('booking/_partial/week_title.html.twig', ['cycle_type' => 'abcd', 'first_shift' => ['start' => $start]]);

        $this->assertSame($title, preg_replace('/\s+/', ' ', trim(strip_tags($html))));
        // The letter of the generated shifts (app:shift:generate).
        $this->assertStringEndsWith('(' . $service->getWeekCycleLetter($start) . ')', $title);
    }

    public function weekTitleProvider(): array
    {
        return [
            'without reference' => ['', '2027-01-04', 'Semaine #01 (A)'],
            'reference 2026-12-28, week 53' => ['2026-12-28', '2026-12-28', 'Semaine #53 (A)'],
            'reference 2026-12-28, week 1' => ['2026-12-28', '2027-01-04', 'Semaine #01 (B)'],
            'reference 2026-12-28, week 2' => ['2026-12-28', '2027-01-11', 'Semaine #02 (C)'],
        ];
    }

    public function testFromTheReferenceTheWeek53AndTheWeek1HaveDifferentIndexes(): void
    {
        $twig = new Environment(new ArrayLoader([
            'index' => '{{ week_cycle_index(day) }}',
        ]));
        $twig->addExtension(new WeekCycleExtension(new WeekCycleService('2026-12-28')));

        $this->assertSame('0', $twig->render('index', ['day' => new \DateTime('2026-12-31')]));
        $this->assertSame('1', $twig->render('index', ['day' => new \DateTime('2027-01-07')]));
    }
}
