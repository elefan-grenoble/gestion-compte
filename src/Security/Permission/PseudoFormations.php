<?php

namespace App\Security\Permission;

use App\Entity\Beneficiary;
use App\Entity\User;
use App\Service\BeneficiaryService;
use App\Service\ShiftService;

/**
 * Who is in each pseudo-formation (PermissionCatalog::PSEUDO_FORMATIONS): not
 * given by hand like a formation, but true or not for an account at a given time.
 */
class PseudoFormations
{
    private ShiftService $shiftService;

    private BeneficiaryService $beneficiaryService;

    public function __construct(ShiftService $shiftService, BeneficiaryService $beneficiaryService)
    {
        $this->shiftService = $shiftService;
        $this->beneficiaryService = $beneficiaryService;
    }

    /**
     * @param null|User $user null when not logged in
     */
    public function isIn(string $pseudoFormation, ?User $user): bool
    {
        if (PermissionCatalog::PUBLIC === $pseudoFormation) {
            return true;
        }
        if (null === $user) {
            return false;
        }
        if (PermissionCatalog::MEMBER === $pseudoFormation) {
            return true;
        }

        /** @var null|Beneficiary $beneficiary an admin account may have none */
        $beneficiary = $user->getBeneficiary();
        if (null === $beneficiary) {
            return false;
        }

        switch ($pseudoFormation) {
            case PermissionCatalog::NOT_NEW:
                return !$this->beneficiaryService->isNew($beneficiary);

            case PermissionCatalog::ON_SHIFT:
                return $this->isOnShift($beneficiary);
        }

        throw new \InvalidArgumentException(sprintf('Unknown pseudo-formation "%s".', $pseudoFormation));
    }

    /**
     * From 1 h before the start of one of today's shifts to 2 h after its end.
     */
    private function isOnShift(Beneficiary $beneficiary): bool
    {
        $startAfter = new \DateTime('yesterday');
        $startAfter->setTime(23, 59, 59);
        $startBefore = new \DateTime('+1 hour');
        $endAfter = new \DateTime('-2 hours');

        return $this->shiftService->isBeneficiaryHasShifts($beneficiary, $startAfter, $startBefore, $endAfter);
    }
}
