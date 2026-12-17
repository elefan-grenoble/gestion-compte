<?php

namespace App\Security\Permission;

use App\Entity\Beneficiary;
use App\Service\ShiftService;

/**
 * The pseudo-formation "En créneau": a member who is no longer a beginner, from
 * 1 h before the start of one of today's shifts to 2 h after its end.
 * Same rule as CodeVoter::canView().
 */
class OnShift
{
    private ShiftService $shiftService;

    public function __construct(ShiftService $shiftService)
    {
        $this->shiftService = $shiftService;
    }

    public function isOnShift(Beneficiary $beneficiary): bool
    {
        if ($this->shiftService->isBeginner($beneficiary)) {
            return false;
        }

        $startAfter = new \DateTime('yesterday');
        $startAfter->setTime(23, 59, 59);
        $startBefore = new \DateTime('+1 hour');
        $endAfter = new \DateTime('-2 hours');

        return $this->shiftService->isBeneficiaryHasShifts($beneficiary, $startAfter, $startBefore, $endAfter);
    }
}
