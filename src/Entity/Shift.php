<?php

namespace App\Entity;

use App\Helper\FrenchDate;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\Collection;

/**
 * Shift.
 *
 * @ORM\Table(name="shift")
 *
 * @ORM\HasLifecycleCallbacks()
 *
 * @ORM\Entity(repositoryClass="App\Repository\ShiftRepository")
 */
class Shift
{
    /**
     * @var int
     *
     * @ORM\Column(name="id", type="integer")
     *
     * @ORM\Id
     *
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    private $id;

    /**
     * @var \DateTime
     *
     * @ORM\Column(name="start", type="datetime")
     */
    private $start;

    /**
     * @var \DateTime
     *
     * @ORM\Column(name="end", type="datetime")
     */
    private $end;

    /**
     * @var \DateTime
     *
     * @ORM\Column(name="booked_time", type="datetime", nullable=true)
     */
    private $bookedTime;

    /**
     * @var bool
     *
     * @ORM\Column(name="was_carried_out", type="boolean", options={"default" : 0})
     */
    private $wasCarriedOut;

    /**
     * @ORM\ManyToOne(targetEntity="Beneficiary", inversedBy="shifts")
     *
     * @ORM\JoinColumn(name="shifter_id", referencedColumnName="id")
     */
    private $shifter;

    /**
     * @ORM\ManyToOne(targetEntity="User")
     *
     * @ORM\JoinColumn(name="booker_id", referencedColumnName="id")
     */
    private $booker;

    /**
     * @ORM\ManyToOne(targetEntity="Beneficiary", inversedBy="reservedShifts")
     *
     * @ORM\JoinColumn(name="last_shifter_id", referencedColumnName="id")
     */
    private $lastShifter;

    /**
     * One Shift has one Formation.
     *
     * @ORM\ManyToOne(targetEntity="Formation")
     *
     * @ORM\JoinColumn(name="formation_id", referencedColumnName="id", onDelete="SET NULL")
     */
    private $formation;

    /**
     * The shift is reserved to new beneficiaries ("nouveau" status).
     * Not a formation: it is chosen in the same dropdown, so it excludes a formation.
     *
     * @var bool
     *
     * @ORM\Column(name="new_beneficiary_only", type="boolean", options={"default" : 0}, nullable=false)
     */
    private $newBeneficiaryOnly = false;

    /**
     * One Shift has One Job.
     *
     * @ORM\ManyToOne(targetEntity="Job", inversedBy="shifts", fetch="EAGER")
     *
     * @ORM\JoinColumn(name="job_id", referencedColumnName="id", nullable=false)
     */
    private $job;

    /**
     * One Shift may have been created from One PeriodPosition.
     *
     * @ORM\ManyToOne(targetEntity="PeriodPosition", inversedBy="shifts")
     *
     * @ORM\JoinColumn(name="position_id", referencedColumnName="id", onDelete="SET NULL")
     */
    private $position;

    /**
     * @ORM\OneToMany(targetEntity="TimeLog", mappedBy="shift")
     */
    private $timeLogs;

    /**
     * @ORM\OneToMany(targetEntity="ShiftFreeLog", mappedBy="shift")
     */
    private $freeLogs;

    /**
     * @var bool
     *
     * @ORM\Column(name="locked", type="boolean", options={"default" : 0}, nullable=false)
     */
    private $locked = false;

    /**
     * @var bool
     *
     * @ORM\Column(name="fixe", type="boolean", options={"default" : 0}, nullable=false)
     */
    private $fixe = false;

    /**
     * @var \DateTime
     *
     * @ORM\Column(name="created_at", type="datetime")
     */
    private $createdAt;

    /**
     * @ORM\ManyToOne(targetEntity="User")
     *
     * @ORM\JoinColumn(name="created_by_id", referencedColumnName="id")
     */
    private $createdBy;

    public function __construct()
    {
        $this->wasCarriedOut = false;
    }

    /**
     * Example: "vendredi 22 juillet de 09:30 à 12:30 [#0001 Prénom NOM]".
     */
    public function __toString()
    {
        return FrenchDate::format($this->getStart(), 'EEEE d MMMM') . ' de ' . $this->getStart()->format('G\hi') . ' à ' . $this->getEnd()->format('G\hi') . ' [' . $this->getShifter() . ']';
    }

    /**
     * @ORM\PrePersist
     */
    public function setCreatedAtValue()
    {
        if (!$this->createdAt) {
            $this->createdAt = new \DateTime();
        }
    }

    /**
     * Get id.
     *
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Set start.
     *
     * @param \DateTime $start
     *
     * @return Shift
     */
    public function setStart($start)
    {
        $this->start = $start;

        return $this;
    }

    /**
     * Get start.
     *
     * @return \DateTime
     */
    public function getStart()
    {
        return $this->start;
    }

    /**
     * Set end.
     *
     * @param \DateTime $end
     *
     * @return Shift
     */
    public function setEnd($end)
    {
        $this->end = $end;

        return $this;
    }

    /**
     * Get end.
     *
     * @return \DateTime
     */
    public function getEnd()
    {
        return $this->end;
    }

    /**
     * Set bookedTime.
     *
     * @param \DateTime $bookedTime
     *
     * @return BookedShift
     */
    public function setBookedTime($bookedTime)
    {
        $this->bookedTime = $bookedTime;

        return $this;
    }

    /**
     * Get bookedTime.
     *
     * @return \DateTime
     */
    public function getBookedTime()
    {
        return $this->bookedTime;
    }

    /**
     * Set wasCarriedOut.
     *
     * @param bool $wasCarriedOut
     *
     * @return BookedShift
     */
    public function setWasCarriedOut($wasCarriedOut)
    {
        $this->wasCarriedOut = $wasCarriedOut;

        return $this;
    }

    /**
     * Get wasCarriedOut.
     *
     * @return bool
     */
    public function getWasCarriedOut()
    {
        return $this->wasCarriedOut;
    }

    /**
     * Validate shift participation.
     *
     * @return BookedShift
     */
    public function validateShiftParticipation()
    {
        $this->setWasCarriedOut(true);

        return $this;
    }

    /**
     * Invalidate shift participation.
     *
     * @return BookedShift
     */
    public function invalidateShiftParticipation()
    {
        $this->setWasCarriedOut(false);

        return $this;
    }

    /**
     * Set booker.
     *
     * @return BookedShift
     */
    public function setBooker(?User $booker = null)
    {
        $this->booker = $booker;

        return $this;
    }

    /**
     * Get booker.
     *
     * @return User
     */
    public function getBooker()
    {
        return $this->booker;
    }

    /**
     * Set shifter.
     *
     * @return BookedShift
     */
    public function setShifter(?Beneficiary $shifter = null)
    {
        $this->shifter = $shifter;

        return $this;
    }

    /**
     * Get shifter: none while the shift is free.
     *
     * @return null|Beneficiary
     */
    public function getShifter()
    {
        return $this->shifter;
    }

    public function getDuration()
    {
        $diff = date_diff($this->start, $this->end);

        return $diff->h * 60 + $diff->i;
    }

    public function getIntervalCode()
    {
        return $this->start->format('H-i') . $this->end->format('H-i');
    }

    /**
     * Set formation.
     *
     * @return Shift
     */
    public function setFormation(?Formation $formation = null)
    {
        $this->formation = $formation;

        return $this;
    }

    /**
     * Get formation.
     *
     * @return null|Formation
     */
    public function getFormation()
    {
        return $this->formation;
    }

    public function setNewBeneficiaryOnly(bool $newBeneficiaryOnly): self
    {
        $this->newBeneficiaryOnly = $newBeneficiaryOnly;

        return $this;
    }

    /**
     * True when only new beneficiaries can book this shift.
     */
    public function isNewBeneficiaryOnly(): bool
    {
        return $this->newBeneficiaryOnly;
    }

    /**
     * True when the shift is restricted to some beneficiaries:
     * those who have its formation, or the new ones.
     */
    public function hasRequirement(): bool
    {
        return null !== $this->formation || $this->newBeneficiaryOnly;
    }

    /**
     * Set job.
     *
     * @return Shift
     */
    public function setJob(?Job $job = null)
    {
        $this->job = $job;

        return $this;
    }

    /**
     * Get job.
     *
     * @return Job
     */
    public function getJob()
    {
        return $this->job;
    }

    /**
     * free // unbook.
     *
     * @return Shift
     */
    public function free()
    {
        $this->setBooker(null);
        $this->setBookedTime(null);
        $this->setShifter(null);
        $this->setFixe(false);

        return $this;
    }

    /**
     * Return true if the shift is in the past.
     *
     * @return bool
     */
    public function getIsPast()
    {
        $now = new \DateTime('now');

        return $this->end < $now;
    }

    /**
     * Return true if the shift is now.
     *
     * @return bool
     */
    public function getIsCurrent()
    {
        $now = new \DateTime('now');

        return ($this->start < $now) && ($now < $this->end);
    }

    /**
     * Return true if the shift is now or in the past.
     *
     * @return bool
     */
    public function getIsPastOrCurrent()
    {
        return $this->getIsPast() or $this->getIsCurrent();
    }

    /**
     * Return true if the shift is in the future.
     *
     * @return bool
     */
    public function getIsFuture()
    {
        return !$this->getIsPastOrCurrent();
    }

    /**
     * Return true if the shift is not in the past, not current, and close enough.
     *
     * @return bool
     */
    public function getIsUpcoming()
    {
        return $this->isBefore('2 days');
    }

    /**
     * Return true if the shift starts before the duration given as parameter.
     *
     * @param string $duration
     *
     * @return bool
     */
    public function isBefore($duration)
    {
        $futureDate = new \DateTime($duration);
        $futureDate->setTime(23, 59, 59);

        return $this->getIsFuture() && ($this->start < $futureDate);
    }

    /**
     * The rule of TIME_LOG_SAVING_SHIFT_FREE_MIN_TIME_IN_ADVANCE_DAYS, shared
     * by the services and the templates: true when a minimum time in advance
     * is set (a number of days, 0 included: not on the same day) and the
     * shift starts within it. Without one (null, empty), a shift can be freed
     * at any time.
     *
     * @param mixed $days
     */
    public function isWithinMinTimeInAdvance($days): bool
    {
        return is_numeric($days) && $this->isBefore($days . ' days');
    }

    /**
     * Set lastShifter.
     *
     * @return Shift
     */
    public function setLastShifter(?Beneficiary $lastShifter = null)
    {
        $this->lastShifter = $lastShifter;

        return $this;
    }

    /**
     * Get lastShifter.
     *
     * @return null|Beneficiary
     */
    public function getLastShifter()
    {
        return $this->lastShifter;
    }

    /**
     * Add timeLog.
     *
     * @return Shift
     */
    public function addTimeLog(TimeLog $timeLog)
    {
        $this->timeLogs[] = $timeLog;

        return $this;
    }

    /**
     * Whether nobody holds the shift while its time is still counted for a
     * membership: the shift took place and its holder was removed since.
     * A shift freed the usual way has no time left on it (its logs are
     * deleted or cancel each other).
     */
    public function isCountedWithoutShifter(): bool
    {
        if (null !== $this->shifter) {
            return false;
        }
        $time = 0;
        foreach ($this->timeLogs as $log) {
            $time += $log->getTime();
        }

        return $time > 0;
    }

    /**
     * Remove timeLog.
     */
    public function removeTimeLog(TimeLog $timeLog)
    {
        $this->timeLogs->removeElement($timeLog);
    }

    /**
     * Get timeLogs.
     *
     * @return Collection
     */
    public function getTimeLogs()
    {
        return $this->timeLogs;
    }

    public function isLocked(): ?bool
    {
        return $this->locked;
    }

    public function setLocked(?bool $locked): void
    {
        $this->locked = $locked;
    }

    public function isFixe(): ?bool
    {
        return $this->fixe;
    }

    public function setFixe(?bool $fixe): void
    {
        $this->fixe = $fixe;
    }

    /**
     * Set position.
     *
     * @return Shift
     */
    public function setPosition(?PeriodPosition $position = null)
    {
        $this->position = $position;

        return $this;
    }

    /**
     * Position of the typical week the shift was generated from, if any.
     */
    public function getPosition(): ?PeriodPosition
    {
        return $this->position;
    }

    /**
     * Get createdAt.
     *
     * @return \DateTime
     */
    public function getCreatedAt()
    {
        return $this->createdAt;
    }

    /**
     * Set createdBy.
     *
     * @return Shift
     */
    public function setCreatedBy(?User $createdBy = null)
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    /**
     * Get createdBy.
     *
     * @return User
     */
    public function getCreatedBy()
    {
        return $this->createdBy;
    }

    /**
     * Return true if this is the first ever shift by the shifter.
     *
     * @return bool
     */
    public function isFirstByShifter()
    {
        if ($this->getShifter()) {
            // last? beneficiary->shifts are ordered by start DESC
            if ($this === $this->getShifter()->getShifts()->last()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Example: "22/07/2022 - 9h30 à 12h30".
     */
    public function getDisplayDateSeperateTime()
    {
        return $this->getStart()->format('d/m/Y') . ' - ' . $this->getStart()->format('G\hi') . ' à ' . $this->getEnd()->format('G\hi');
    }

    /**
     * Example: "22/07/2022 de 9h30 à 12h30".
     */
    public function getDisplayDateWithTime()
    {
        return $this->getStart()->format('d/m/Y') . ' de ' . $this->getStart()->format('G\hi') . ' à ' . $this->getEnd()->format('G\hi');
    }

    /**
     * Example: "vendredi 22 juillet de 9h30 à 12h30".
     */
    public function getDisplayDateLongWithTime()
    {
        return FrenchDate::format($this->getStart(), 'EEEE d MMMM') . ' de ' . $this->getStart()->format('G\hi') . ' à ' . $this->getEnd()->format('G\hi');
    }

    /**
     * Example: "vendredi 22 juillet 2022 de 9h30 à 12h30".
     */
    public function getDisplayDateFullWithTime()
    {
        return FrenchDate::format($this->getStart(), 'EEEE d MMMM y') . ' de ' . $this->getStart()->format('G\hi') . ' à ' . $this->getEnd()->format('G\hi');
    }
}
