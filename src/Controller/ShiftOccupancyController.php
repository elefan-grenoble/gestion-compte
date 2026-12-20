<?php

namespace App\Controller;

use App\Entity\Shift;
use App\Service\ShiftOccupancyService;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Occupancy of the shifts over a period, to show the members where hands are
 * missing.
 *
 * Open to every logged-in member: the page gives numbers only, never who
 * holds a shift (see ShiftRepository::findOccupancyRows()).
 *
 * @Route("booking")
 */
class ShiftOccupancyController extends AbstractController
{
    /**
     * @Route("/shortage", name="booking_shortage", methods={"GET"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function shortageAction(Request $request, ShiftOccupancyService $occupancy): Response
    {
        $today = new \DateTimeImmutable('today');
        $query = $request->query;

        $kind = $query->get('period', ShiftOccupancyService::PERIOD_DAYS);
        $kind = is_string($kind) ? $kind : '';
        // Only a whole number is a number of days: "1.5" is refused rather than read as 1.
        // 0 is out of bounds, and only matters to the period that uses the number of days.
        $typedDays = $query->get('days', (string) ShiftOccupancyService::DEFAULT_DAYS);
        $typedDays = is_scalar($typedDays) ? trim((string) $typedDays) : '';
        $days = false === filter_var($typedDays, FILTER_VALIDATE_INT) ? 0 : (int) $typedDays;
        $start = self::parseDay($query->get('start'));
        $end = self::parseDay($query->get('end'));

        $show = $query->get('show', ShiftOccupancyService::SHOW_INCOMPLETE);
        if (!in_array($show, [ShiftOccupancyService::SHOW_INCOMPLETE, ShiftOccupancyService::SHOW_FULL, ShiftOccupancyService::SHOW_ALL], true)) {
            $show = ShiftOccupancyService::SHOW_INCOMPLETE;
        }
        $hideFullDays = $query->getBoolean('hide_full_days');
        $hiddenJobs = array_map('intval', array_filter((array) $query->get('hide_jobs', []), 'is_scalar'));

        $parameters = [
            'kind' => $kind,
            // As typed, so that a refused value is still there to correct.
            'days' => $typedDays,
            // Proposed in the "from… to…" fields as long as the member has not filled them.
            'start' => $start ?? $today,
            'end' => $end ?? $today->modify('+7 days'),
            'max_days' => ShiftOccupancyService::MAX_DAYS,
            'is_sunday' => '7' === $today->format('N'),
            'show' => $show,
            'hide_full_days' => $hideFullDays,
            'hidden_jobs' => $hiddenJobs,
            'error' => null,
            'period' => null,
        ];

        try {
            $period = $occupancy->resolvePeriod($kind, $today, $days, $start, $end);
        } catch (\InvalidArgumentException $e) {
            return $this->render('booking/shortage.html.twig', array_merge($parameters, ['error' => $e->getMessage()]));
        }

        $rows = $this->getDoctrine()->getRepository(Shift::class)
            ->findOccupancyRows($period['start'], $period['end']->modify('+1 day'))
        ;
        $slots = $occupancy->buildSlots($rows);
        $weeks = $occupancy->weeklyRates($slots, $period);
        $distribution = $occupancy->distribution($rows);

        $weekEndingOn = [];
        foreach ($weeks as $week) {
            $weekEndingOn[$week['last']->format('Y-m-d')] = $week;
        }

        return $this->render('booking/shortage.html.twig', array_merge($parameters, [
            'period' => $period,
            'slots_by_day' => $occupancy->slotsByDay($slots, $show, $hideFullDays, $hiddenJobs),
            'jobs' => $occupancy->jobs($slots),
            'totals' => $occupancy->totals($slots),
            'weeks' => $weeks,
            'week_ending_on' => $weekEndingOn,
            'distribution' => $distribution,
        ]));
    }

    /**
     * A day given as Y-m-d, null when missing or not a date.
     *
     * @param mixed $value
     */
    private static function parseDay($value): ?\DateTimeImmutable
    {
        if (!is_string($value) || '' === $value) {
            return null;
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $day && $day->format('Y-m-d') === $value ? $day : null;
    }
}
