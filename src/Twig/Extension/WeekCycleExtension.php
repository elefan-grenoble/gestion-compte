<?php

namespace App\Twig\Extension;

use App\Service\WeekCycleService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Week of the ABCD cycle of a date in the templates, computed like the
 * generation of the shifts and the start of the cycles (see WeekCycleService).
 */
class WeekCycleExtension extends AbstractExtension
{
    /** @var WeekCycleService */
    private $weekCycleService;

    public function __construct(WeekCycleService $weekCycleService)
    {
        $this->weekCycleService = $weekCycleService;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('week_cycle_index', [$this->weekCycleService, 'getWeekCycleIndex']),
            new TwigFunction('week_cycle_letter', [$this->weekCycleService, 'getWeekCycleLetter']),
        ];
    }
}
