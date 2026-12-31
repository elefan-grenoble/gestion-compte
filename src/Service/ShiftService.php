<?php

namespace App\Service;

use App\Entity\Beneficiary;
use App\Entity\Membership;
use App\Entity\PeriodPosition;
use App\Entity\Shift;
use App\Entity\ShiftBucket;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Common\Collections\ArrayCollection;
use App\Entity\ShiftFreeLog;
use Doctrine\Common\Collections\Collection;

class ShiftService
{
    private $em;
    private $beneficiaryService;
    private $membershipService;
    private $due_duration_by_cycle;
    private $min_shift_duration;
    private $newUserStartAsBeginner;
    private $allowExtraShifts;
    private $maxTimeInAdvanceToBookExtraShifts;
    private $forbidShiftOverlapTime;
    private $use_fly_and_fixed;
    private $fly_and_fixed_allow_fixed_shift_free;
    private $use_time_log_saving;
    private $time_log_saving_shift_free_min_time_in_advance_days;
    private $time_log_saving_shift_free_allow_only_if_enough_saving;

    public function __construct(
        EntityManagerInterface $em,
        BeneficiaryService $beneficiaryService,
        MembershipService $membershipService,
        $due_duration_by_cycle,
        $min_shift_duration,
        $newUserStartAsBeginner,
        $allowExtraShifts,
        $maxTimeInAdvanceToBookExtraShifts,
        $forbidShiftOverlapTime,
        bool $use_fly_and_fixed,
        bool $fly_and_fixed_allow_fixed_shift_free,
        bool $use_time_log_saving,
        $time_log_saving_shift_free_min_time_in_advance_days,
        bool $time_log_saving_shift_free_allow_only_if_enough_saving
    ) {
        $this->em = $em;
        $this->beneficiaryService = $beneficiaryService;
        $this->membershipService = $membershipService;
        $this->due_duration_by_cycle = $due_duration_by_cycle;
        $this->min_shift_duration = $min_shift_duration;
        $this->newUserStartAsBeginner = $newUserStartAsBeginner;
        $this->allowExtraShifts = $allowExtraShifts;
        $this->maxTimeInAdvanceToBookExtraShifts = $maxTimeInAdvanceToBookExtraShifts;
        $this->forbidShiftOverlapTime = $forbidShiftOverlapTime;
        $this->use_fly_and_fixed = $use_fly_and_fixed;
        $this->fly_and_fixed_allow_fixed_shift_free = $fly_and_fixed_allow_fixed_shift_free;
        $this->use_time_log_saving = $use_time_log_saving;
        $this->time_log_saving_shift_free_min_time_in_advance_days = $time_log_saving_shift_free_min_time_in_advance_days;
        $this->time_log_saving_shift_free_allow_only_if_enough_saving = $time_log_saving_shift_free_allow_only_if_enough_saving;
    }

    /**
     * Return the remaining amount of time to book by the given membership in the current cycle.
     *
     * @return mixed
     */
    public function remainingToBook(Membership $member)
    {
        $cycle_end = $this->membershipService->getEndOfCycle($member);

        return $this->due_duration_by_cycle - $member->getShiftTimeCount($cycle_end);
    }

    /**
     * Check if a beneficiary can book on the given cycle.
     *
     * @param int $cycle
     *
     * @return bool
     */
    public function canBookOnCycle(Beneficiary $beneficiary, $cycle)
    {
        return $this->canBookDuration($beneficiary, $this->min_shift_duration, $cycle);
    }

    /**
     * Check if a beneficiary can book an extra shift.
     *
     * @return bool
     */
    public function canBookExtraShift(Beneficiary $beneficiary, Shift $shift)
    {
        if (true === $this->allowExtraShifts && null === $this->maxTimeInAdvanceToBookExtraShifts) {
            return true;
        }

        return true === $this->allowExtraShifts && $shift->isBefore($this->maxTimeInAdvanceToBookExtraShifts);
    }

    /**
     * Check if a beneficiary can book an extra shift bucket.
     *
     * @return bool
     */
    public function canBookExtraShiftBucket(Beneficiary $beneficiary, ShiftBucket $shiftBucket)
    {
        return $this->canBookExtraShift($beneficiary, $shiftBucket->getFirst());
    }

    /**
     * Check if a beneficiary can book on the current and next cycles.
     *
     * @return bool
     */
    public function canBookSomething(Beneficiary $beneficiary)
    {
        if (true === $this->allowExtraShifts) {
            return true;
        }

        return $this->canBookOnCycle($beneficiary, 0) || $this->canBookOnCycle($beneficiary, 1);
    }

    /**
     * Check if a beneficiary do not have booked a shift that overlaps the current.
     *
     * @return bool
     */
    public function canBookShift(Beneficiary $beneficiary, Shift $currentShift)
    {
        if ($this->forbidShiftOverlapTime < 0) {
            return true;
        }
        $shifts = $beneficiary->getShifts()->filter(function ($shift) use ($currentShift) {
            $start = (clone $shift->getStart())->add(\DateInterval::createFromDateString($this->forbidShiftOverlapTime . ' minutes'));
            $end = (clone $shift->getEnd())->sub(\DateInterval::createFromDateString($this->forbidShiftOverlapTime . ' minutes'));

            return ($currentShift->getStart() < $end
                && $currentShift->getEnd() >= $shift->getEnd())
                || ($currentShift->getEnd() > $start
                && $currentShift->getStart() <= $shift->getStart());
        });

        return $shifts->count() == 0;
    }

    /**
     * Check if a beneficiary can book a specific duration on the given cycle.
     *
     * @param int   $cycle
     * @param mixed $duration
     *
     * @return bool
     */
    public function canBookDuration(Beneficiary $beneficiary, $duration, $cycle = 0)
    {
        if (true === $this->allowExtraShifts && null === $this->maxTimeInAdvanceToBookExtraShifts) {
            return true;
        }

        $member = $beneficiary->getMembership();
        $beneficiary_cycle_shift_duration = $this->beneficiaryService->getCycleShiftDurationSum($beneficiary, $cycle);
        $cycle_end = $this->membershipService->getEndOfCycle($member, $cycle);
        $membership_counter = $member->getShiftTimeCount($cycle_end);

        // check if beneficiary booked time is ok
        // if timecount < due_duration_by_cycle : some shift to catchup, can book more than what's due
        if ($membership_counter >= $this->due_duration_by_cycle && $beneficiary_cycle_shift_duration >= $this->due_duration_by_cycle) { // Beneficiary is already ok
            return false;
        }

        // Check if there is some time to catchup for the membership
        if ($duration + $membership_counter <= ($cycle + 1) * $this->due_duration_by_cycle) {
            return true;
        }

        // No time to catchup, check if this beneficiary can book on this cycle
        return $duration + $beneficiary_cycle_shift_duration <= ($cycle + 1) * $this->due_duration_by_cycle;
    }

    /**
     * Get total shift time for a cycle.
     *
     * @return float|int
     */
    public function shiftTimeByCycle(Membership $member)
    {
        return $this->due_duration_by_cycle * count($member->getBeneficiaries());
    }

    /**
     * Get beneficiaries who can book for the current and next cycles.
     *
     * @return Collection
     */
    public function getBeneficiariesWhoCanBook(Membership $member)
    {
        return $member->getBeneficiaries()->filter(function ($beneficiary) {
            return $this->canBookSomething($beneficiary);
        });
    }

    /**
     * Get beneficiaries who can book for the given cycle.
     *
     * @param int $cycle
     *
     * @return Collection
     */
    public function getBeneficiariesWhoCanBookForCycle(Membership $member, $cycle = 0)
    {
        return $member->getBeneficiaries()->filter(function ($beneficiary) use ($cycle) {
            return $this->canBookOnCycle($beneficiary, $cycle);
        });
    }

    public function isShiftBookable(Shift $shift, ?Beneficiary $beneficiary = null)
    {
        if (!$beneficiary) {
            return true;
        }

        // Do not book old or locked or booked shifts
        if ($shift->getIsPast() || $shift->isLocked() || $shift->getShifter()) {
            return false;
        }
        // Do not book pre-booked shift
        if ($shift->getLastShifter() && $beneficiary->getId() != $shift->getLastShifter()->getId()) {
            return false;
        }
        // Do not book shift the beneficiary cannot handle (formation)
        if ($shift->getFormation() && !$beneficiary->getFormations()->contains($shift->getFormation())) {
            return false;
        }
        // Do not book shift reserved to new beneficiaries if the beneficiary is not new
        if ($shift->isNewBeneficiaryOnly() && !$this->beneficiaryService->isNew($beneficiary)) {
            return false;
        }
        // First shift ever of the beneficiary, check he or she is not the first one to book the bucket
        if ($this->isBeginner($beneficiary) && $this->isShiftEmpty($shift)) {
            return false;
        }
        // Check that beneficiary did not book a shift that overlaps the current
        if (!$this->canBookShift($beneficiary, $shift)) {
            return false;
        }

        // membership rules (exemption, withdrawn, frozen)
        $member = $beneficiary->getMembership();
        if ($member->isCurrentlyExemptedFromShifts($shift->getStart())) {
            return false;
        }
        if ($member->isWithdrawn()) {
            return false;
        }
        if ($member->getFirstShiftDate() > $shift->getStart()) {
            return false;
        }
        if ($member->getFrozen()) {
            $cycle_end = $this->membershipService->getEndOfCycle($member);
            // current cycle : cannot book when frozen
            if ($shift->getStart() <= $cycle_end) {
                return false;
            }
            // next cycle : cannot book if frozen
            if ($shift->getStart() > $cycle_end && !$member->getFrozenChange()) {
                return false;
            }
        }

        // TODO refactor code to remove shift_cycle
        // canBookDuration method should not use TimeLog but request shifts
        $shift_cycle = $this->membershipService->getCycleNumber($member, $shift->getStart());

        return $this->canBookDuration($beneficiary, $shift->getDuration(), $shift_cycle) or $this->canBookExtraShift($beneficiary, $shift);
    }

    /**
     * Check if the beneficiary is able to free the shift.
     *
     * @param mixed $from_admin
     *
     * @return array
     */
    public function canFreeShift(?Beneficiary $beneficiary, Shift $shift, $from_admin = false)
    {
        // init
        $result = true;
        $message = '';

        // cannot free a shift without shifter
        if (!$shift->getShifter()) {
            $result = false;
            $message = "Impossible de libérer le créneau car il n'est actuellement pas réservé.";
        }
        // can only free shift "owned" by beneficiary
        elseif ($shift->getShifter() != $beneficiary) {
            $result = false;
            $message = "Impossible de libérer le créneau car il n'est pas réservé par ce membre.";
        }

        // extra rules if free action not coming from admin
        if (!$from_admin) {
            // cannot free a past or current shift
            if ($shift->getIsPast() || $shift->getIsCurrent()) {
                $result = false;
                $message = 'Impossible de libérer un créneau dans le passé.';
            }

            // Fly & fixed:
            // - check if there is a rule allowing to free fixed shifts
            if ($this->use_fly_and_fixed) {
                if ($shift->isFixe() && !$this->fly_and_fixed_allow_fixed_shift_free) {
                    $result = false;
                    $message = 'Impossible de libérer un créneau fixe.';
                }
            }

            // Saving account mode
            // - check if there is a min time in advance rule & that it is respected
            // - check if there is a min savingTime amount rule & shifter has enough time on its savingTime
            if ($this->use_time_log_saving && $shift->getShifter()) {
                $member = $shift->getShifter()->getMembership();
                // a number of days, 0 included (not on the same day); empty: no rule
                if (is_numeric($this->time_log_saving_shift_free_min_time_in_advance_days)) {
                    if ($shift->isBefore($this->time_log_saving_shift_free_min_time_in_advance_days . ' days')) {
                        $result = false;
                        $message = 0 == $this->time_log_saving_shift_free_min_time_in_advance_days
                            ? 'Impossible de libérer un créneau le jour même.'
                            : 'Impossible de libérer un créneau si peu de temps en avance (minimum ' . $this->time_log_saving_shift_free_min_time_in_advance_days . ' jours).';
                    }
                }
                if ($this->time_log_saving_shift_free_allow_only_if_enough_saving) {
                    $member_saving_now = $member->getSavingTimeCount();
                    if ($shift->getDuration() > $member_saving_now) {
                        $result = false;
                        $message = 'Impossible de libérer le créneau car sa durée dépasse la capacité du compteur épargne du membre.';
                    }
                }
            }
        }

        return ['result' => $result, 'message' => $message];
    }

    /**
     * Check if the beneficiary is a beginner, eg : no shift completed.
     *
     * @return bool
     */
    public function isBeginner(Beneficiary $beneficiary)
    {
        if (!$this->newUserStartAsBeginner) {
            return false;
        }

        return !$this->hasPreviousValidShifts($beneficiary);
    }

    /**
     * Check if the given beneficiary did at least one shift.
     *
     * @return bool
     */
    public function hasPreviousValidShifts(Beneficiary $beneficiary)
    {
        $shifts = $beneficiary->getShifts()->filter(function (Shift $shift) {
            return $shift->getStart() < new \DateTime('now');
        });

        return $shifts->count() > 0;
    }

    /**
     * Check if the bucket of the given shift doesn't contain any shifters.
     *
     * @param mixed $shift
     *
     * @return bool
     */
    public function isShiftEmpty($shift)
    {
        $shifts = $this->em->getRepository(Shift::class)->findAlreadyBookedShiftsOfBucket($shift);

        return count($shifts) === 0;
    }

    public function getBookableShifts(ShiftBucket $bucket, ?Beneficiary $beneficiary = null)
    {
        if (!$beneficiary) {
            // return all free shifts
            $bookableShifts = $bucket->getShifts()->filter(function (Shift $shift) {
                return !$shift->getShifter();
            });
        } else {
            if ($bucket->canBookInterval($beneficiary)) {
                $bookableShifts = $bucket->getShifts()->filter(function (Shift $shift) use ($beneficiary) {
                    return $this->isShiftBookable($shift, $beneficiary);
                });
            } else {
                $bookableShifts = new ArrayCollection();
            }
        }

        return $bookableShifts;
    }

    /*
     * Renvoie le premier shift bookable.
     * @param ShiftBucket $bucket
     * @param Beneficiary|null $beneficiary
     * @return mixed|null
     */
    public function getFirstBookable(ShiftBucket $bucket, ?Beneficiary $beneficiary = null)
    {
        if ($beneficiary && $this->isBucketBookable($bucket, $beneficiary)) {
            $bookableShifts = $this->getBookableShifts($bucket, $beneficiary);
            $iterator = ShiftBucket::filterByFormations($bookableShifts, $beneficiary->getFormations(), $this->isNewAmong($bookableShifts, $beneficiary))->getIterator();
            $iterator->uasort(function (Shift $a, Shift $b) use ($beneficiary) {
                return ShiftBucket::compareShifts($a, $b, $beneficiary);
            });
            $sorted = new ArrayCollection(iterator_to_array($iterator));

            return $sorted->isEmpty() ? null : $sorted->first();
        }

        return null;

    }

    /*
     * Renvoie le nombre de shits bookable.
     * @param ShiftBucket $bucket
     * @param Beneficiary|null $beneficiary
     * @return int
     */
    public function getBookableShiftsCount(ShiftBucket $bucket, ?Beneficiary $beneficiary = null)
    {
        $bookableShifts = $this->getBookableShifts($bucket, $beneficiary);

        if (!$beneficiary) {
            return count($bookableShifts);
        }

        return count(ShiftBucket::filterByFormations($bookableShifts, $beneficiary->getFormations(), $this->isNewAmong($bookableShifts, $beneficiary)));
    }

    /**
     * Whether the beneficiary is new, when it matters for choosing among the given shifts:
     * only when one of them is reserved to new beneficiaries (isNew() may query the database).
     *
     * @param iterable<Shift> $shifts
     */
    private function isNewAmong($shifts, Beneficiary $beneficiary): bool
    {
        foreach ($shifts as $shift) {
            if ($shift->isNewBeneficiaryOnly()) {
                return $this->beneficiaryService->isNew($beneficiary);
            }
        }

        return false;
    }

    public function isBucketBookable(ShiftBucket $bucket, ?Beneficiary $beneficiary = null)
    {
        return $this->getBookableShiftsCount($bucket, $beneficiary) > 0;
    }

    public function getShiftsForBeneficiary(ShiftBucket $bucket, Beneficiary $beneficiary)
    {
        $bookableShifts = $this->getBookableShifts($bucket, $beneficiary);
        $bookableIntersectFormations = ShiftBucket::shiftIntersectFormations($bookableShifts, $beneficiary->getFormations(), $this->isNewAmong($bookableShifts, $beneficiary));

        return $bucket->getShifts()->filter(ShiftBucket::createShiftFilterCallback($bookableIntersectFormations));
    }

    /**
     * build the bucket
     * group similar shifts together (same time & same job).
     *
     * @param mixed $shifts
     */
    public function generateShiftBucketsByDayAndJob($shifts)
    {
        $bucketsByDay = [];

        foreach ($shifts as $shift) {
            $day = $shift->getStart()->format('d m Y');
            $jobId = $shift->getJob()->getId();
            $interval = $shift->getIntervalCode();

            if (!isset($bucketsByDay[$day])) {
                $bucketsByDay[$day] = [];
            }
            if (!isset($bucketsByDay[$day][$jobId])) {
                $bucketsByDay[$day][$jobId] = [];
            }
            if (!isset($bucketsByDay[$day][$jobId][$interval])) {
                $bucket = new ShiftBucket();
                $bucketsByDay[$day][$jobId][$interval] = $bucket;
            }
            $bucketsByDay[$day][$jobId][$interval]->addShift($shift);
        }

        return $bucketsByDay;
    }

    /**
     * Place the buckets of one day on lines, for every planning (public and admin).
     *
     * - one single line as long as nothing happens in parallel, whatever the job;
     * - a new line is opened only when buckets of different jobs overlap;
     * - buckets of the same job may overlap on their line (hand-over between two shifters): they are
     *   then staggered, each one on a "level" (the display shifts it a bit down) so the overlap is visible;
     * - at a given time, a bucket goes preferably on a line whose last bucket has the same job
     *   (the closest one if there are several), otherwise on the first line where it fits;
     * - a bucket that continues one of the same job on its line (hand-over) is flagged, the display need not repeat the job name;
     * - periods inside the day without any bucket are returned as pauses.
     *
     * @param array<int|string, array<int|string, ShiftBucket>> $bucketsByJob [jobId => [interval => ShiftBucket]]
     *
     * @return array{lines: int, levels: array<int, int>, items: array<int, array{bucket: ShiftBucket, line: int, level: int, continues: bool}>, pauses: array<int, array{start: \DateTime, end: \DateTime}>}
     */
    public function layoutBucketsInLines(array $bucketsByJob): array
    {
        $buckets = [];
        foreach ($bucketsByJob as $bucketsByInterval) {
            foreach ($bucketsByInterval as $bucket) {
                $buckets[] = $bucket;
            }
        }
        usort($buckets, static function (ShiftBucket $a, ShiftBucket $b) {
            return [$a->getStart()->getTimestamp(), $a->getEnd()->getTimestamp()] <=> [$b->getStart()->getTimestamp(), $b->getEnd()->getTimestamp()];
        });

        // Doctrine hands out a single instance per job, so the instance identifies the job
        $jobKeyOf = static function (ShiftBucket $bucket): string {
            return 'job' . spl_object_id($bucket->getJob());
        };
        // each line holds its placed buckets: ['start', 'end', 'job', 'level']
        $lines = [];
        $items = [];
        $overlapping = static function (array $line, int $start, int $end): array {
            return array_filter($line, static function (array $placed) use ($start, $end) {
                return $placed['start'] < $end && $start < $placed['end'];
            });
        };
        // a bucket fits on a line if it only overlaps buckets of its own job
        $fits = static function (array $line, int $start, int $end, string $jobKey) use ($overlapping): bool {
            foreach ($overlapping($line, $start, $end) as $placed) {
                if ($placed['job'] !== $jobKey) {
                    return false;
                }
            }

            return true;
        };
        $place = static function (ShiftBucket $bucket, string $jobKey, int $index) use (&$lines, &$items, $overlapping) {
            $start = $bucket->getStart()->getTimestamp();
            $end = $bucket->getEnd()->getTimestamp();
            $usedLevels = array_column($overlapping($lines[$index] ?? [], $start, $end), 'level');
            $level = 0;
            while (in_array($level, $usedLevels, true)) {
                ++$level;
            }
            // a bucket of the same job that is still going on, or ends right when this one starts: this one continues it
            $continues = [] !== array_filter($lines[$index] ?? [], static function (array $placed) use ($start, $jobKey) {
                return $placed['job'] === $jobKey && $placed['end'] >= $start;
            });
            $lines[$index][] = ['start' => $start, 'end' => $end, 'job' => $jobKey, 'level' => $level];
            $items[] = ['bucket' => $bucket, 'line' => $index, 'level' => $level, 'continues' => $continues];
        };
        // job and end of the bucket that ends last on a line
        $lastOf = static function (array $line): array {
            $last = $line[0];
            foreach ($line as $placed) {
                if ($placed['end'] >= $last['end']) {
                    $last = $placed;
                }
            }

            return $last;
        };

        $i = 0;
        $count = count($buckets);
        while ($i < $count) {
            // buckets starting at the same time are placed together, those that can join their job first
            $start = $buckets[$i]->getStart()->getTimestamp();
            $group = [];
            while ($i < $count && $buckets[$i]->getStart()->getTimestamp() === $start) {
                $group[] = $buckets[$i++];
            }

            $others = [];
            foreach ($group as $bucket) {
                $jobKey = $jobKeyOf($bucket);
                $end = $bucket->getEnd()->getTimestamp();
                $best = null;
                $bestEnd = 0;
                foreach ($lines as $index => $line) {
                    $last = $lastOf($line);
                    if ($last['job'] === $jobKey && $fits($line, $start, $end, $jobKey) && (null === $best || $last['end'] > $bestEnd)) {
                        $best = $index;
                        $bestEnd = $last['end'];
                    }
                }
                if (null === $best) {
                    $others[] = $bucket;
                } else {
                    $place($bucket, $jobKey, $best);
                }
            }

            foreach ($others as $bucket) {
                $jobKey = $jobKeyOf($bucket);
                $end = $bucket->getEnd()->getTimestamp();
                $target = count($lines);
                foreach ($lines as $index => $line) {
                    if ($fits($line, $start, $end, $jobKey)) {
                        $target = $index;

                        break;
                    }
                }
                $place($bucket, $jobKey, $target);
            }
        }

        // pauses: time inside the day covered by no bucket at all
        $pauses = [];
        $coveredUntil = null;
        foreach ($buckets as $bucket) {
            if (null !== $coveredUntil && $bucket->getStart()->getTimestamp() > $coveredUntil->getTimestamp()) {
                $pauses[] = ['start' => clone $coveredUntil, 'end' => clone $bucket->getStart()];
            }
            if (null === $coveredUntil || $bucket->getEnd()->getTimestamp() > $coveredUntil->getTimestamp()) {
                $coveredUntil = $bucket->getEnd();
            }
        }

        return [
            'lines' => count($lines),
            'levels' => array_map(static function (array $line) {
                return max(array_column($line, 'level'));
            }, $lines),
            'items' => $items,
            'pauses' => $pauses,
        ];
    }

    /**
     * Filter bucketsByDay by filling (empty / partial / full).
     *
     * @param mixed $bucketsByDay
     */
    public function filterBucketsByDayAndJobByFilling($bucketsByDay, ?string $filling = null)
    {
        if ($filling) {
            foreach ($bucketsByDay as $day => $bucketsByJob) {
                foreach ($bucketsByJob as $jobId => $bucketByInterval) {
                    foreach ($bucketByInterval as $interval => $bucket) {
                        $nbShifts = count($bucket->getShifts());
                        $nbBookableShifts = count($this->getBookableShifts($bucket));
                        if (
                            ($filling == 'empty' and $nbBookableShifts != $nbShifts)
                            || ($filling == 'full' and $nbBookableShifts != 0)
                            || ($filling == 'partial' and ($nbBookableShifts == $nbShifts or $nbBookableShifts == 0))
                        ) {
                            unset($bucketsByDay[$day][$jobId][$interval]);
                            if (count($bucketsByDay[$day][$jobId]) == 0) {
                                unset($bucketsByDay[$day][$jobId]);
                                if (count($bucketsByDay[$day]) == 0) {
                                    unset($bucketsByDay[$day]);
                                }
                            }
                        }
                    }
                }
            }
        }

        return $bucketsByDay;
    }

    /**
     * @param mixed $shifts
     *
     * @return array
     */
    public function generateShiftBuckets($shifts)
    {
        $buckets = [];
        foreach ($shifts as $shift) {
            $key = $shift->getIntervalCode() . $shift->getJob()->getId();
            if (!isset($buckets[$key])) {
                $bucket = new ShiftBucket();
                $buckets[$key] = $bucket;
            }
            $buckets[$key]->addShift($shift);
        }

        return $buckets;
    }

    /**
     * Create a ShiftBucket from a single Shift.
     *
     * @return ShiftBucket
     */
    public function getShiftBucketFromShift(Shift $shift)
    {
        $shiftBucket = new ShiftBucket();
        $shifts = $this->em->getRepository(Shift::class)->findBy([
            'job' => $shift->getJob(),
            'start' => $shift->getStart(),
            'end' => $shift->getEnd(),
        ]);
        $shiftBucket->addShifts($shifts);

        return $shiftBucket;
    }

    public function getMinimalShiftDuration()
    {
        return $this->min_shift_duration;
    }

    /**
     * Remove all empty shifts from an array of shift buckets.
     *
     * @param mixed $buckets
     *
     * @return array
     */
    public function removeEmptyShift($buckets)
    {
        foreach ($buckets as $bucket) {
            $bucket->removeEmptyShift();
        }

        return $buckets;
    }

    /**
     * Check if the beneficiary has shifts that match parameters.
     *
     * @param Datetime $start_before
     * @param Datetime $start_after
     *
     * @return bool
     */
    public function isBeneficiaryHasShifts(Beneficiary $beneficiary, \DateTime $start_after, \DateTime $start_before, \DateTime $end_after)
    {
        $beneficiaryShifts = $this->em->getRepository(Shift::class)->findShiftsForBeneficiary(
            $beneficiary,
            $start_after,
            null,
            $start_before,
            $end_after
        );

        return !$beneficiaryShifts->isEmpty();
    }

    /**
     * Get number of shifts for a given beneficiary, with possible filters on PeriodPosition, wasCarriedOut & endBeforeNow.
     *
     * @param bool $wasCarriedOut
     * @param bool $endBeforeNow
     */
    public function getBeneficiaryShiftCount(Beneficiary $beneficiary, ?PeriodPosition $position = null, $wasCarriedOut = null, $endBeforeNow = false)
    {
        return $this->em->getRepository(Shift::class)->getBeneficiaryShiftCount(
            $beneficiary,
            $position,
            $wasCarriedOut,
            $endBeforeNow
        );
    }

    /**
     * Get number of freed shifts for a given beneficiary, with possible filter on PeriodPosition.
     */
    public function getBeneficiaryShiftFreedCount(Beneficiary $beneficiary, ?PeriodPosition $position = null)
    {
        return $this->em->getRepository(ShiftFreeLog::class)->getBeneficiaryShiftFreedCount(
            $beneficiary,
            $position
        );
    }
}
