<?php

namespace App\Validator\Constraints;

use App\Service\WeekCycleService;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Checks on the server what the calendar of the form lets pick: the week of
 * the cycle is the one of WeekCycleService, as everywhere else.
 */
class CycleBoundaryValidator extends ConstraintValidator
{
    /** @var WeekCycleService */
    private $weekCycleService;

    public function __construct(WeekCycleService $weekCycleService)
    {
        $this->weekCycleService = $weekCycleService;
    }

    /**
     * @param mixed $value a date; anything else (an empty field...) is left to the other constraints
     */
    public function validate($value, Constraint $constraint): void
    {
        if (!$constraint instanceof CycleBoundary) {
            throw new UnexpectedTypeException($constraint, CycleBoundary::class);
        }
        if (!$value instanceof \DateTimeInterface) {
            return;
        }

        $end = CycleBoundary::END === $constraint->boundary;
        // The Sunday of a week D, or the Monday of a week A.
        $isoWeekday = $end ? '7' : '1';
        $weekIndex = $end ? 3 : 0;

        if ($value->format('N') !== $isoWeekday || $this->weekCycleService->getWeekCycleIndex($value) !== $weekIndex) {
            $this->context->buildViolation($end ? $constraint->endMessage : $constraint->startMessage)->addViolation();
        }
    }
}
