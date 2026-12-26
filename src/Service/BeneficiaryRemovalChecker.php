<?php

namespace App\Service;

use App\Entity\Beneficiary;
use App\Entity\Shift;

/**
 * Tells why a beneficiary cannot be removed yet.
 *
 * A beneficiary who still holds a post is not removed: the post is freed
 * first, the usual way, which notifies them and leaves a trace. This covers
 * the shifts that have not ended (to come or in progress) and the fixed
 * posts, from which the next shifts would be generated.
 */
class BeneficiaryRemovalChecker
{
    /**
     * @return string[] one message per reason, none when the beneficiary can be removed
     */
    public function reasonsNotToRemove(Beneficiary $beneficiary): array
    {
        $reasons = [];

        $shifts = count($this->shiftsNotEnded($beneficiary));
        if ($shifts > 0) {
            $reasons[] = sprintf(
                1 === $shifts
                    ? '%s est inscrit⋅e à %d créneau à venir ou en cours : libérez-le avant de supprimer.'
                    : '%s est inscrit⋅e à %d créneaux à venir ou en cours : libérez-les avant de supprimer.',
                $beneficiary->getDisplayName(),
                $shifts
            );
        }

        $positions = count($beneficiary->getPeriodPositions());
        if ($positions > 0) {
            $reasons[] = sprintf(
                1 === $positions
                    ? '%s tient %d poste fixe : libérez-le avant de supprimer.'
                    : '%s tient %d postes fixes : libérez-les avant de supprimer.',
                $beneficiary->getDisplayName(),
                $positions
            );
        }

        return $reasons;
    }

    /**
     * @return Shift[]
     */
    private function shiftsNotEnded(Beneficiary $beneficiary): array
    {
        $notEnded = [];
        foreach ($beneficiary->getShifts() as $shift) {
            if (!$shift->getIsPast()) {
                $notEnded[] = $shift;
            }
        }

        return $notEnded;
    }
}
