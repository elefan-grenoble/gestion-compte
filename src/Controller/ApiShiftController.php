<?php

namespace App\Controller;

use App\Entity\Shift;
use App\Repository\ShiftRepository;
use App\Service\ShiftBookingService;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Read access to the shifts, for the tools of the cooperative that need them
 * (attendance sheets, follow-up of the participation, shifts to fill...).
 *
 * Called with an OAuth bearer token (api firewall) of a user allowed to
 * manage the shifts, asked for with the scope api_shifts_read: the token a
 * tool gets to log a member in (scope oauth_login) is refused. Dates are ISO 8601; errors are
 * {"error": {"code": "...", "message": "..."}}.
 *
 * @Route("api/v1")
 */
class ApiShiftController extends AbstractApiController
{
    private const MAX_PERIOD_DAYS = 31;

    /**
     * The shifts overlapping a period.
     *
     * Query: from, to (required; a date alone means the whole day, "to"
     * included), status (all, free, booked), job and beneficiary (ids), page
     * and limit.
     *
     * @Route("/shifts", name="api_v1_shifts", methods={"GET"})
     *
     * @Security("is_granted('ROLE_SHIFT_MANAGER') and is_granted('ROLE_API_SHIFTS_READ')")
     */
    public function listAction(Request $request): JsonResponse
    {
        $query = $request->query;

        $from = $this->parseDate($query->get('from'), false);
        $to = $this->parseDate($query->get('to'), true);
        if (null === $from || null === $to) {
            return $this->error(400, 'invalid_period', 'The "from" and "to" parameters are required, as an ISO 8601 date or date-time.');
        }
        if ($from >= $to) {
            return $this->error(400, 'invalid_period', 'The "from" date must be before the "to" date.');
        }
        if ($to > (clone $from)->modify('+' . self::MAX_PERIOD_DAYS . ' days')) {
            return $this->error(400, 'range_too_large', sprintf('The period cannot exceed %d days.', self::MAX_PERIOD_DAYS));
        }

        $filter = $query->get('status', ShiftRepository::FILTER_ALL);
        if (!in_array($filter, [ShiftRepository::FILTER_ALL, ShiftRepository::FILTER_FREE, ShiftRepository::FILTER_BOOKED], true)) {
            return $this->error(400, 'invalid_parameter', 'The "status" parameter must be all, free or booked.');
        }

        $job = $this->positiveInt($query->get('job'), null);
        $beneficiary = $this->positiveInt($query->get('beneficiary'), null);
        $pagination = $this->readPage($query);
        if (false === $job || false === $beneficiary || null === $pagination) {
            return $this->error(400, 'invalid_parameter', sprintf('"job", "beneficiary", "page" and "limit" must be positive integers ("limit" up to %d).', self::MAX_LIMIT));
        }
        [$page, $limit] = $pagination;

        $shifts = $this->getDoctrine()->getRepository(Shift::class)->findOverlappingPaginated(
            $from,
            $to,
            $filter,
            $job,
            $beneficiary,
            $limit,
            ($page - 1) * $limit
        );

        $items = [];
        foreach ($shifts as $shift) {
            $items[] = $this->normalize($shift);
        }

        return $this->paginated($items, $page, $limit, count($shifts));
    }

    /**
     * One shift.
     *
     * @Route("/shifts/{id}", name="api_v1_shift", methods={"GET"}, requirements={"id"="\d{1,10}"})
     *
     * @Security("is_granted('ROLE_SHIFT_MANAGER') and is_granted('ROLE_API_SHIFTS_READ')")
     */
    public function showAction(int $id): JsonResponse
    {
        $shift = $this->getDoctrine()->getRepository(Shift::class)->find($id);
        if (!$shift) {
            return $this->error(404, 'shift_not_found', 'No such shift.');
        }

        return new JsonResponse($this->normalize($shift));
    }

    /**
     * Record that the shifter of the shift was there or not.
     *
     * Body: {"wasCarriedOut": true}. The time log follows, as when a manager
     * validates the shift in the application.
     *
     * @Route("/shifts/{id}/validate", name="api_v1_shift_validate", methods={"POST"}, requirements={"id"="\d{1,10}"})
     *
     * @Security("is_granted('ROLE_SHIFT_MANAGER') and is_granted('ROLE_API_SHIFTS_WRITE')")
     */
    public function validateAction(int $id, Request $request, ShiftBookingService $bookingService): JsonResponse
    {
        $shift = $this->findShift($id);
        if (null === $shift) {
            return $this->error(404, 'shift_not_found', 'No shift with this id.');
        }

        $body = $this->readJsonBody($request);
        $wasCarriedOut = $body['wasCarriedOut'] ?? null;
        if (null === $body || !is_bool($wasCarriedOut)) {
            return $this->error(422, 'invalid_body', 'The body must be a JSON object with a boolean "wasCarriedOut".');
        }

        if (null === $shift->getShifter()) {
            return $this->error(409, 'no_shifter', 'Nobody is booked on this shift.');
        }
        // The entity has no "absent" state apart from "not validated": an absence can always be recorded.
        if ($wasCarriedOut && $shift->getWasCarriedOut()) {
            return $this->error(409, 'already_validated', 'The participation was already validated.');
        }

        $bookingService->setParticipation($shift, $wasCarriedOut);

        return new JsonResponse($this->normalize($shift));
    }

    private function findShift(int $id): ?Shift
    {
        $shift = $this->getDoctrine()->getRepository(Shift::class)->find($id);

        return $shift instanceof Shift ? $shift : null;
    }

    /**
     * The body of the request as an array (a JSON object), or null.
     *
     * @return null|array<string, mixed>
     */
    private function readJsonBody(Request $request): ?array
    {
        $decoded = json_decode($request->getContent(), true);

        return is_array($decoded) && ([] === $decoded || array_keys($decoded) !== range(0, count($decoded) - 1)) ? $decoded : null;
    }

    /**
     * A shift as the API gives it. The shifter is named, without contact
     * details (email, phone, address).
     *
     * @return array<string, mixed>
     */
    private function normalize(Shift $shift): array
    {
        $job = $shift->getJob();
        $formation = $shift->getFormation();
        $shifter = $shift->getShifter();

        return [
            'id' => $shift->getId(),
            'start' => $shift->getStart()->format(\DateTime::ATOM),
            'end' => $shift->getEnd()->format(\DateTime::ATOM),
            'job' => ['id' => $job->getId(), 'name' => $job->getName()],
            'formation' => $formation ? ['id' => $formation->getId(), 'name' => $formation->getName()] : null,
            'shifter' => $shifter ? [
                'id' => $shifter->getId(),
                'memberNumber' => (int) $shifter->getMembership()->getMemberNumber(), // a bigint column: a string for Doctrine
                'firstname' => $shifter->getFirstname(),
                'lastname' => $shifter->getLastname(),
            ] : null,
            'bookedAt' => $shift->getBookedTime() ? $shift->getBookedTime()->format(\DateTime::ATOM) : null,
            'wasCarriedOut' => (bool) $shift->getWasCarriedOut(),
            'locked' => (bool) $shift->isLocked(),
            'fixed' => (bool) $shift->isFixe(),
        ];
    }
}
