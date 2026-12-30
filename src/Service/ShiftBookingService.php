<?php

namespace App\Service;

use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Entity\User;
use App\Event\ShiftBookedEvent;
use App\Event\ShiftInvalidatedEvent;
use App\Event\ShiftValidatedEvent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The writes of the booking of a shift and of the validation of its
 * participation, shared by the pages of the application and the API.
 *
 * The rules that tell whether the action is allowed (ShiftService::isShiftBookable(),
 * the roles, the voters) stay with the caller: here the action is done, and
 * the events that follow (time logs, emails) are dispatched.
 */
class ShiftBookingService
{
    /** @var EntityManagerInterface */
    private $em;

    /** @var EventDispatcherInterface */
    private $eventDispatcher;

    public function __construct(EntityManagerInterface $em, EventDispatcherInterface $eventDispatcher)
    {
        $this->em = $em;
        $this->eventDispatcher = $eventDispatcher;
    }

    /**
     * Book the shift for the beneficiary.
     *
     * The booker and the booking time are kept when the shift was already
     * booked by somebody (a shift that is booked again after a pre-booking).
     * The first shift date of the membership is set when it has none.
     */
    public function book(Shift $shift, Beneficiary $beneficiary, ?User $booker, bool $fixed, bool $fromAdmin): void
    {
        if ($fromAdmin || !(bool) $shift->getBooker()) {
            $shift->setBooker($booker);
            $shift->setBookedTime(new \DateTime('now'));
        }
        $shift->setShifter($beneficiary);
        $shift->setLastShifter(null);
        $shift->setFixe($fixed);
        $this->em->persist($shift);

        $member = $beneficiary->getMembership();
        if (null == $member->getFirstShiftDate()) {
            $firstDate = new \DateTime('now');
            $firstDate->setTime(0, 0, 0);
            $member->setFirstShiftDate($firstDate);
            $this->em->persist($member);
        }

        $this->em->flush();

        $this->eventDispatcher->dispatch(new ShiftBookedEvent($shift, $fromAdmin), ShiftBookedEvent::NAME);
    }

    /**
     * Validate (the beneficiary was there) or invalidate (not there) the
     * participation to the shift, which has a shifter.
     */
    public function setParticipation(Shift $shift, bool $wasCarriedOut): void
    {
        if ($wasCarriedOut) {
            $shift->validateShiftParticipation();
        } else {
            $shift->invalidateShiftParticipation();
        }

        $this->em->persist($shift);
        $this->em->flush();

        if ($wasCarriedOut) {
            $this->eventDispatcher->dispatch(new ShiftValidatedEvent($shift), ShiftValidatedEvent::NAME);
        } else {
            $this->eventDispatcher->dispatch(new ShiftInvalidatedEvent($shift, $shift->getShifter()), ShiftInvalidatedEvent::NAME);
        }
    }
}
