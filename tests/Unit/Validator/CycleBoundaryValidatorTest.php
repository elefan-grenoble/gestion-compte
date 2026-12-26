<?php

namespace App\Tests\Unit\Validator;

use App\Service\WeekCycleService;
use App\Validator\Constraints\CycleBoundary;
use App\Validator\Constraints\CycleBoundaryValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * A shift exemption covers whole cycles: the server refuses a start that is
 * not the Monday of a week A and an end that is not the Sunday of a week D,
 * with the week of the cycle of WeekCycleService.
 *
 * @internal
 *
 * @covers \App\Validator\Constraints\CycleBoundaryValidator
 */
class CycleBoundaryValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): CycleBoundaryValidator
    {
        return new CycleBoundaryValidator(new WeekCycleService('2026-12-28'));
    }

    /**
     * @dataProvider validDatesProvider
     */
    public function testTheFirstAndTheLastDayOfACycleAreAccepted(string $boundary, string $date): void
    {
        $this->validator->validate(new \DateTime($date), new CycleBoundary(['boundary' => $boundary]));

        $this->assertNoViolation();
    }

    public function validDatesProvider(): array
    {
        return [
            'start: the reference Monday' => [CycleBoundary::START, '2026-12-28'],
            'start: four weeks later' => [CycleBoundary::START, '2027-01-25'],
            'end: the Sunday before the reference (ISO week 52, week D)' => [CycleBoundary::END, '2026-12-27'],
            'end: the last day of the first cycle' => [CycleBoundary::END, '2027-01-24'],
        ];
    }

    /**
     * @dataProvider invalidDatesProvider
     */
    public function testAnyOtherDayIsRefused(string $boundary, string $date, string $message): void
    {
        $constraint = new CycleBoundary(['boundary' => $boundary]);

        $this->validator->validate(new \DateTime($date), $constraint);

        $this->buildViolation($constraint->{$message})->assertRaised();
    }

    public function invalidDatesProvider(): array
    {
        return [
            'start: ISO week 1 of 2027 is week B from the reference' => [CycleBoundary::START, '2027-01-04', 'startMessage'],
            'start: a Tuesday of a week A' => [CycleBoundary::START, '2026-12-29', 'startMessage'],
            'start: a Sunday of a week D' => [CycleBoundary::START, '2027-01-24', 'startMessage'],
            'end: the Sunday of ISO week 4 is in week A from the reference' => [CycleBoundary::END, '2027-01-31', 'endMessage'],
            'end: a Saturday of a week D' => [CycleBoundary::END, '2027-01-23', 'endMessage'],
            'end: a Monday of a week A' => [CycleBoundary::END, '2026-12-28', 'endMessage'],
        ];
    }

    public function testWithoutReferenceTheIsoWeekNumberDecides(): void
    {
        $this->validator = new CycleBoundaryValidator(new WeekCycleService(''));
        $this->validator->initialize($this->context);

        $this->validator->validate(new \DateTime('2027-01-04'), new CycleBoundary(['boundary' => CycleBoundary::START]));

        $this->assertNoViolation();
    }

    public function testAnEmptyDateIsLeftToTheOtherConstraints(): void
    {
        $this->validator->validate(null, new CycleBoundary());

        $this->assertNoViolation();
    }
}
