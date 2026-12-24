<?php

namespace App\EventListener;

use App\Entity\Beneficiary;
use App\Entity\PeriodPosition;
use App\Entity\Shift;
use App\Entity\TimeLog;
use Doctrine\ORM\Event\LifecycleEventArgs;

/**
 * Detaches what a beneficiary leaves behind when it is removed, so that no
 * shift is deleted with it.
 *
 * The history belongs to the store: a shift that took place stays, with what
 * was recorded, without the name of who held it. This runs for every removal
 * of a Beneficiary, whether it is removed on its own or with its membership,
 * at the time of EntityManager::remove(): the changes made here are written by
 * the same flush, before the rows are deleted.
 *
 * A beneficiary who still holds a post (a shift that has not ended, a fixed
 * post) is not removed: see BeneficiaryRemovalChecker, which the controllers
 * ask first. Reaching this listener with such a beneficiary is a mistake of
 * the caller, and nothing is freed silently.
 */
class BeneficiaryRemovalListener
{
    public function preRemove(LifecycleEventArgs $args): void
    {
        $beneficiary = $args->getObject();
        if (!$beneficiary instanceof Beneficiary) {
            return;
        }

        if (count($beneficiary->getPeriodPositions()) > 0) {
            throw new \LogicException(sprintf('Beneficiary %d still holds a fixed post: free it before removing the beneficiary.', $beneficiary->getId()));
        }

        $em = $args->getEntityManager();
        $user = $beneficiary->getUser();

        /** @var Shift $shift */
        foreach ($beneficiary->getShifts() as $shift) {
            if (!$shift->getIsPast()) {
                throw new \LogicException(sprintf('Beneficiary %d still holds shift %d, which has not ended: free it before removing the beneficiary.', $beneficiary->getId(), $shift->getId()));
            }
            // The shift took place: it stays in the history, carried out or
            // not, without its holder. Its time logs are lines of the time
            // account of the membership: they stay as long as the membership
            // does, and go with it when the whole membership is deleted.
            $shift->setShifter(null);
        }

        /** @var Shift $shift */
        foreach ($beneficiary->getReservedShifts() as $shift) {
            $shift->setLastShifter(null);
        }

        // What the account did stays, without its author: these columns have
        // no ON DELETE rule and would make the removal fail.
        foreach ($em->getRepository(Shift::class)->findBy(['booker' => $user]) as $shift) {
            $shift->setBooker(null);
        }
        foreach ($em->getRepository(Shift::class)->findBy(['createdBy' => $user]) as $shift) {
            $shift->setCreatedBy(null);
        }
        foreach ($em->getRepository(PeriodPosition::class)->findBy(['booker' => $user]) as $position) {
            $position->setBooker(null);
        }
        foreach ($em->getRepository(TimeLog::class)->findBy(['createdBy' => $user]) as $log) {
            $log->setCreatedBy(null);
        }
    }
}
