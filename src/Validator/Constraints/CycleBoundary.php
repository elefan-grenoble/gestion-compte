<?php

namespace App\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

/**
 * The date is the first day (the Monday of a week A) or the last day (the
 * Sunday of a week D) of a cycle.
 *
 * @Annotation
 */
class CycleBoundary extends Constraint
{
    public const START = 'start';
    public const END = 'end';

    /** @var string START (first day of a cycle) or END (its last day) */
    public $boundary = self::START;

    /** @var string */
    public $startMessage = 'La date doit être le premier jour d\'un cycle : le lundi d\'une semaine A.';

    /** @var string */
    public $endMessage = 'La date doit être le dernier jour d\'un cycle : le dimanche d\'une semaine D.';
}
