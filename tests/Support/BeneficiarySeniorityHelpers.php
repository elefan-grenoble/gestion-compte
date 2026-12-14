<?php

namespace App\Tests\Support;

use App\Entity\Beneficiary;
use App\Entity\Shift;

/**
 * Helpers shared by the tests of the "new beneficiary" status.
 *
 * @internal
 */
trait BeneficiarySeniorityHelpers
{
    private function backdate(Beneficiary $beneficiary, \DateTimeInterface $createdAt): void
    {
        $property = new \ReflectionProperty(Beneficiary::class, 'createdAt');
        $property->setAccessible(true);
        $property->setValue($beneficiary, $createdAt);
    }

    private function addShifts(Beneficiary $beneficiary, int $count, bool $carriedOut, string $end = '-1 day'): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $shift = new Shift();
            $shift->setWasCarriedOut($carriedOut);
            $shift->setEnd(new \DateTime($end));
            $beneficiary->addShift($shift);
        }
    }
}
