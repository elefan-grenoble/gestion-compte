<?php

namespace App\Service;

use App\Entity\Membership;
use App\Entity\MembershipShiftExemption;
use App\Entity\Registration;
use App\Entity\Shift;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use App\Entity\PeriodPosition;
use App\Entity\PeriodPositionFreeLog;
use App\Entity\ShiftFreeLog;

class MembershipService
{
    private $container;
    protected $em;
    protected $registration_duration;
    protected $registration_every_civil_year;
    protected $cycle_type;

    /** @var int */
    protected $cycle_days;
    protected $use_fly_and_fixed;
    protected $fly_and_fixed_entity_flying;

    /** @var WeekCycleService */
    protected $week_cycle_service;

    public function __construct(ContainerInterface $container, EntityManagerInterface $em, ?WeekCycleService $week_cycle_service = null)
    {
        $this->container = $container;
        $this->em = $em;
        $this->registration_duration = $this->container->getParameter('registration_duration');
        $this->registration_every_civil_year = $this->container->getParameter('registration_every_civil_year');
        $this->cycle_type = $this->container->getParameter('cycle_type');
        // cycles of weeks (abcd) always last 4 weeks
        $this->cycle_days = $this->cycle_type === 'abcd' ? 28 : self::durationInDays($this->container->getParameter('cycle_duration'));
        $this->use_fly_and_fixed = $this->container->getParameter('use_fly_and_fixed');
        $this->fly_and_fixed_entity_flying = $this->container->getParameter('fly_and_fixed_entity_flying');
        $this->week_cycle_service = $week_cycle_service ?? new WeekCycleService();
    }

    /**
     * Number of days of a duration such as CYCLE_DURATION ("28 days", "4 weeks").
     */
    public static function durationInDays(string $duration): int
    {
        $start = new \DateTimeImmutable('2000-01-03');

        return (int) $start->diff($start->modify('+' . $duration))->days;
    }

    /**
     * Number of days of a cycle.
     */
    public function getCycleDurationInDays(): int
    {
        return $this->cycle_days;
    }

    /**
     * Return autocomplete information.
     */
    public function getAutocompleteMemberships()
    {
        $returnArray = [];
        $memberships = $this->em->getRepository(Membership::class)->findAllActive();

        foreach ($memberships as $membership) {
            $returnArray[$membership->getMemberNumberWithBeneficiaryListString()] = '';
        }

        return $returnArray;
    }

    /**
     * get remainder.
     *
     * @return \DateInterval|false
     *
     * @throws \Exception
     */
    public function getRemainder(Membership $membership)
    {
        return date_diff(new \DateTime('now'), $this->getExpire($membership));
    }

    /**
     * Check if registration is possible.
     *
     * @return bool
     */
    public function canRegister(Membership $membership)
    {
        $expire = $this->getExpire($membership);
        $date = new \DateTime('+28 days');
        $date->setTime(0, 0);

        return $expire < $date;
    }

    /**
     * @param Membership $membership
     */
    public function getExpire($membership): ?\DateTime
    {
        if ($this->registration_every_civil_year) {
            if ($membership->getLastRegistration()) {
                $expire = $membership->getLastRegistration()->getDate();
            } else {
                $expire = new \DateTime('-1 year');
            }
            $expire = new \DateTime('last day of December ' . $expire->format('Y'));
        } else {
            if ($membership->getLastRegistration()) {
                $expire = clone $membership->getLastRegistration()->getDate();
                $expire = $expire->add(\DateInterval::createFromDateString($this->registration_duration));
                $expire->modify('-1 day');
            } else {
                $expire = new \DateTime('-1 day');
            }
        }
        $expire->setTime(23, 59, 59);

        return $expire;
    }

    /**
     * @return bool
     *
     * @throws \Exception
     */
    public function isUptodate(Membership $member)
    {
        $expire = $this->getExpire($member);
        $today = new \DateTime('now');
        $today->setTime(0, 0);

        return $expire > $today;
    }

    /**
     * Get start date of current cycle.
     *
     * @param int                     $cycleOffset
     * @param null|\DateTimeInterface $now         the day the current cycle is the one of (today by default)
     *
     * @return null|\Datetime
     */
    public function getStartOfCycle(Membership $member, $cycleOffset = 0, ?\DateTimeInterface $now = null)
    {
        // init
        $now = $now ? new \DateTime($now->format('Y-m-d H:i:s'), $now->getTimezone()) : new \DateTime('now');
        $date = clone $now;
        if ($this->cycle_type == 'abcd') {
            // Monday of week A of the current cycle
            $date = new \DateTime($this->week_cycle_service->getMondayOfWeekA($now)->format('Y-m-d'), $now->getTimezone());
        } else {
            // firstShiftDate = start of cycle
            $firstShiftDate = $member->getFirstShiftDate();
            if ($firstShiftDate) {
                $date = clone $firstShiftDate;
                // Compute the number of elapsed cycles until today
                $diff = $firstShiftDate->diff($now)->format('%r%a');
                $currentCycleCount = floor((int) $diff / $this->cycle_days);
                $date->modify((($currentCycleCount > 0) ? '+' : '') . ($this->cycle_days * $currentCycleCount) . ' days');
            }
        }
        // Set time to 0h:0m:0s
        $date->setTime(0, 0, 0);
        // offset
        if ($cycleOffset != 0) {
            // Set date cycleOffset
            $date->modify((($cycleOffset > 0) ? '+' : '') . ($this->cycle_days * $cycleOffset) . ' days');
        }

        return $date;
    }

    /**
     * Get end date of current cycle.
     *
     * @param mixed $cycleOffset
     *
     * @return null|\Datetime
     */
    public function getEndOfCycle(Membership $member, $cycleOffset = 0)
    {
        $date = clone $this->getStartOfCycle($member, $cycleOffset);
        $date->modify('+' . ($this->cycle_days - 1) . ' days');
        $date->setTime(23, 59, 59);

        return $date;
    }

    public function getCycleNumber(Membership $member, $date)
    {
        $cycle_end = $this->getEndOfCycle($member, -1);
        for ($cycle = -1; $cycle < 3; ++$cycle) {
            if ($date <= $cycle_end) {
                return $cycle;
            }
            $cycle_end->modify('+' . $this->cycle_days . ' days');
        }

        return null;
    }

    public function getCycleShiftMissedCount(Membership $member, $date)
    {
        $shift_cycle = $this->getCycleNumber($member, $date);
        $cycle_start = $this->getStartOfCycle($member, $shift_cycle);
        $cycle_end = $this->getEndOfCycle($member, $shift_cycle);

        return $this->em->getRepository(Shift::class)->getMemberShiftMissedCount($member, $cycle_start, $cycle_end);
    }

    public function getCycleShiftFreedCount(Membership $member, $date, $less_than_min_time_in_advance_days = null)
    {
        $shift_cycle = $this->getCycleNumber($member, $date);
        $cycle_start = $this->getStartOfCycle($member, $shift_cycle);
        $cycle_end = $this->getEndOfCycle($member, $shift_cycle);

        return $this->em->getRepository(ShiftFreeLog::class)->getMemberShiftFreedCount($member, $cycle_start, $cycle_end, $less_than_min_time_in_advance_days);
    }

    /**
     * Return true if the membership is in a "warning" status.
     */
    public function hasWarningStatus(Membership $member): bool
    {
        $hasWarningStatus = $member->getWithdrawn()
            || $member->getFrozen()
            || $member->isCurrentlyExemptedFromShifts()
            || !$this->isUptodate($member);

        if ($this->use_fly_and_fixed && $this->fly_and_fixed_entity_flying == 'Membership') {
            $hasWarningStatus = $hasWarningStatus || $member->isFlying();
        }

        return $hasWarningStatus;
    }

    public function getPeriodPositions(Membership $member)
    {
        return $this->em->getRepository(PeriodPosition::class)->findByBeneficiaries($member->getBeneficiaries());
    }

    public function getShiftFreeLogs(Membership $member)
    {
        return $this->em->getRepository(ShiftFreeLog::class)->getMemberShiftFreed($member);
    }

    public function getPeriodPositionFreeLogs(Membership $member)
    {
        return $this->em->getRepository(PeriodPositionFreeLog::class)->getMemberPeriodPositionFreed($member);
    }

    public function memberHasShiftsOnExemptionPeriod(MembershipShiftExemption $membershipShiftExemption)
    {
        $shifts = $this->em->getRepository(Shift::class)->findInProgressAndUpcomingShiftsForMembership($membershipShiftExemption->getMembership());

        return $shifts->exists(function ($key, $value) use ($membershipShiftExemption) {
            return $membershipShiftExemption->isCurrent($value->getStart());
        });
    }
}
