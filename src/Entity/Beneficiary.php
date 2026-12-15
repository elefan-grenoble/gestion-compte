<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\OrderBy;
use Symfony\Component\Validator\Constraints as Assert;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;

/**
 * Beneficiary.
 *
 * @ORM\Table(name="beneficiary")
 *
 * @ORM\HasLifecycleCallbacks()
 *
 * @ORM\Entity(repositoryClass="App\Repository\BeneficiaryRepository")
 */
class Beneficiary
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
     * @var string
     *
     * @ORM\Column(name="lastname", type="string", length=255)
     *
     * @Assert\NotBlank(message="Le nom du bénéficiaire est requis")
     */
    private $lastname;

    /**
     * @var string
     *
     * @ORM\Column(name="firstname", type="string", length=255)
     *
     * @Assert\NotBlank(message="Le prénom du bénéficiaire est requis")
     */
    private $firstname;

    /**
     * @var string
     *
     * @ORM\Column(name="phone", type="string", length=255, nullable=true)
     */
    private $phone;

    /**
     * @var Address
     *              One Beneficiary has One Address
     *
     * @ORM\OneToOne(targetEntity="Address", inversedBy="beneficiary", cascade={"persist", "remove"}, orphanRemoval=true)
     *
     * @ORM\JoinColumn(name="address_id", referencedColumnName="id")
     *
     * The address is required or optional depending on ADDRESS_REQUIRED_FOR_MEMBERSHIP (see BeneficiaryType).
     *
     * @Assert\Valid
     */
    private $address;

    /**
     * @var bool
     *
     * @ORM\Column(name="flying", type="boolean", options={"default" : 0}, nullable=false)
     */
    private $flying;

    /**
     * @ORM\OneToOne(targetEntity="User", inversedBy="beneficiary", cascade={"persist", "remove"})
     *
     * @ORM\JoinColumn(name="user_id", referencedColumnName="id",nullable=false)
     *
     * @Assert\NotNull
     *
     * @Assert\Valid
     */
    private $user;

    /**
     * @var Membership
     *
     * @ORM\ManyToOne(targetEntity="Membership", inversedBy="beneficiaries", cascade={"persist"})
     *
     * @ORM\JoinColumn(name="membership_id", referencedColumnName="id", onDelete="CASCADE")
     */
    private $membership;

    /**
     * @ORM\Column(name="openid", type="string", length=255, nullable=true)
     *
     * @var null|string
     */
    protected $openid;

    /**
     * @ORM\Column(name="openid_member_number", type="string", length=255, nullable=true)
     *
     * @var null|string
     */
    protected $openid_member_number;

    /**
     * @ORM\OneToMany(targetEntity="Shift", mappedBy="shifter", cascade={"remove"})
     *
     * @OrderBy({"start" = "DESC"})
     */
    private $shifts;

    /**
     * @ORM\OneToMany(targetEntity="Shift", mappedBy="lastShifter", cascade={"remove"})
     */
    private $reservedShifts;

    /**
     * @ORM\OneToMany(targetEntity="PeriodPosition", mappedBy="shifter", cascade={"persist"})
     */
    private $periodPositions;

    /**
     * @ORM\OneToMany(targetEntity="SwipeCard", mappedBy="beneficiary", cascade={"remove"})
     *
     * @OrderBy({"number" = "DESC"})
     */
    private $swipe_cards;

    /**
     * @ORM\ManyToOne(targetEntity="Commission", inversedBy="owners")
     *
     * @ORM\JoinColumn(name="commission_id", referencedColumnName="id", onDelete="SET NULL")
     */
    private $own;

    /**
     * Many Beneficiary have Many Commissions.
     *
     * @ORM\ManyToMany(targetEntity="Commission", inversedBy="beneficiaries")
     *
     * @ORM\JoinTable(name="beneficiaries_commissions")
     */
    private $commissions;

    /**
     * Many Beneficiary have Many Tasks.
     *
     * @ORM\ManyToMany(targetEntity="Task", mappedBy="owners")
     */
    private $tasks;

    /**
     * Many Beneficiary have Many Formations.
     *
     * @ORM\ManyToMany(targetEntity="Formation", inversedBy="beneficiaries")
     *
     * @ORM\JoinTable(name="beneficiaries_formations")
     */
    private $formations;

    /**
     * @ORM\OneToMany(targetEntity="Proxy", mappedBy="owner", cascade={"persist", "remove"})
     */
    private $received_proxies;

    /**
     * @var \DateTime
     *
     * @ORM\Column(name="created_at", type="datetime")
     */
    private $createdAt;

    /**
     * When the mail "no longer new" was sent (see NoLongerNewCommand): never twice.
     *
     * @var null|\DateTime
     *
     * @ORM\Column(name="no_longer_new_mail_sent_at", type="datetime", nullable=true)
     */
    private $noLongerNewMailSentAt;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->commissions = new ArrayCollection();
        $this->formations = new ArrayCollection();
        $this->shifts = new ArrayCollection();
    }

    public function __toString()
    {
        return $this->getDisplayNameWithMemberNumber();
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
     * Get membernumber.
     *
     * @return int
     */
    public function getMemberNumber()
    {
        $membership = $this->getMembership();
        if (!$membership) {
            return null;
        }

        return $membership->getMemberNumber();
    }

    /**
     * Get firstname.
     *
     * @return string
     */
    public function getFirstname()
    {
        return ucfirst(strtolower($this->firstname));
    }

    /**
     * Set firstname.
     *
     * @param string $firstname
     *
     * @return Beneficiary
     */
    public function setFirstname($firstname)
    {
        $this->firstname = $firstname;

        return $this;
    }

    /**
     * Set lastname.
     *
     * @param string $lastname
     *
     * @return Beneficiary
     */
    public function setLastname($lastname)
    {
        $this->lastname = $lastname;

        return $this;
    }

    /**
     * Get lastname.
     *
     * @return string
     */
    public function getLastname()
    {
        return strtoupper($this->lastname);
    }

    public function getDisplayName(): string
    {
        return $this->getFirstname() . ' ' . $this->getLastname();
    }

    /**
     * /!\ DO NOT MODIFY /!\.
     *
     * Such a method is also used for autocomplete. If you want to
     * change it, you HAVE to adapt the methods used in data
     * transformer: BeneficiaryToStringTransformer. Otherwise,
     * autocomplete will be broken.
     */
    public function getDisplayNameWithMemberNumber(): string
    {
        return '#' . $this->getMemberNumber() . ' ' . $this->getDisplayName();
    }

    public function getPublicDisplayName(): string
    {
        return $this->getFirstname() . ' ' . $this->getLastname()[0];
    }

    public function getPublicDisplayNameWithMemberNumber(): string
    {
        return '#' . $this->getMemberNumber() . ' ' . $this->getPublicDisplayName();
    }

    /**
     * Set email.
     *
     * @param string $email
     *
     * @return Beneficiary
     */
    public function setEmail($email)
    {
        $this->getUser()->setEmail($email);

        return $this;
    }

    /**
     * Get email.
     *
     * @return string
     */
    public function getEmail()
    {
        if ($this->getUser()) {
            return $this->getUser()->getEmail();
        }

        return null;

    }

    public function getOpenId(): ?string
    {
        return $this->openid;
    }

    /**
     * @return $this
     */
    public function setOpenId(?string $id): Beneficiary
    {
        $this->openid = $id;

        return $this;
    }

    public function getOpenIdMemberNumber(): ?string
    {
        return $this->openid_member_number;
    }

    /**
     * @return $this
     */
    public function setOpenIdMemberNumber(?string $number): Beneficiary
    {
        $this->openid_member_number = $number;

        return $this;
    }

    /**
     * Set phone.
     *
     * @param string $phone
     *
     * @return Beneficiary
     */
    public function setPhone($phone)
    {
        $this->phone = $phone;

        return $this;
    }

    /**
     * Get phone.
     *
     * @return string
     */
    public function getPhone()
    {
        return $this->phone;
    }

    /**
     * Set user.
     *
     * @return Beneficiary
     */
    public function setUser(?User $user = null)
    {
        $this->user = $user;

        return $this;
    }

    /**
     * Get user.
     *
     * @return User
     */
    public function getUser()
    {
        return $this->user;
    }

    public function isMain()
    {
        return $this === $this->getMembership()->getMainBeneficiary();
    }

    /**
     * Add commission.
     *
     * @return Beneficiary
     */
    public function addCommission(Commission $commission)
    {
        $this->commissions[] = $commission;

        return $this;
    }

    /**
     * Remove commission.
     */
    public function removeCommission(Commission $commission)
    {
        $this->commissions->removeElement($commission);
    }

    /**
     * Get commissions.
     *
     * @return Collection
     */
    public function getCommissions()
    {
        return $this->commissions;
    }

    public function getOwnedCommissions()
    {
        return $this->commissions->filter(function ($commission) {
            return $commission->getOwners()->contains($this);
        });
    }

    /**
     * Add formation.
     *
     * @return Beneficiary
     */
    public function addFormation(Formation $formation)
    {
        $this->formations[] = $formation;

        return $this;
    }

    /**
     * Remove formation.
     */
    public function removeFormation(Formation $formation)
    {
        $this->formations->removeElement($formation);
    }

    /**
     * Get formations.
     *
     * @return Collection
     */
    public function getFormations()
    {
        return $this->formations;
    }

    /**
     * Set own.
     *
     * @return Beneficiary
     */
    public function setOwn(?Commission $own = null)
    {
        $this->own = $own;

        return $this;
    }

    /**
     * Get own.
     *
     * @return Commission
     */
    public function getOwn()
    {
        return $this->own;
    }

    /**
     * Add shift.
     *
     * @return Beneficiary
     */
    public function addShift(Shift $shift)
    {
        $this->shifts[] = $shift;

        return $this;
    }

    /**
     * Remove shift.
     */
    public function removeShift(Shift $shift)
    {
        $this->shifts->removeElement($shift);
    }

    /**
     * Get shifts.
     *
     * @return Collection
     */
    public function getShifts()
    {
        return $this->shifts;
    }

    /**
     * Add task.
     *
     * @return Beneficiary
     */
    public function addTask(Task $task)
    {
        $this->tasks[] = $task;

        return $this;
    }

    /**
     * Remove task.
     */
    public function removeTask(Task $task)
    {
        $this->tasks->removeElement($task);
    }

    /**
     * Get tasks.
     *
     * @return Collection
     */
    public function getTasks()
    {
        return $this->tasks;
    }

    /**
     * Add receivedProxy.
     *
     * @return Beneficiary
     */
    public function addReceivedProxy(Proxy $receivedProxy)
    {
        $this->received_proxies[] = $receivedProxy;

        return $this;
    }

    /**
     * Remove receivedProxy.
     */
    public function removeReceivedProxy(Proxy $receivedProxy)
    {
        $this->received_proxies->removeElement($receivedProxy);
    }

    /**
     * Get receivedProxies.
     *
     * @return Collection
     */
    public function getReceivedProxies()
    {
        return $this->received_proxies;
    }

    /**
     * Add reservedShift.
     *
     * @return Beneficiary
     */
    public function addReservedShift(Shift $reservedShift)
    {
        $this->reservedShifts[] = $reservedShift;

        return $this;
    }

    /**
     * Remove reservedShift.
     */
    public function removeReservedShift(Shift $reservedShift)
    {
        $this->reservedShifts->removeElement($reservedShift);
    }

    /**
     * Get reservedShifts.
     *
     * @return Collection
     */
    public function getReservedShifts()
    {
        return $this->reservedShifts;
    }

    /**
     * Get periodPositions.
     *
     * @return Collection
     */
    public function getPeriodPositions()
    {
        return $this->periodPositions;
    }

    /**
     * Add swipeCard.
     *
     * @return Beneficiary
     */
    public function addSwipeCard(SwipeCard $swipeCard)
    {
        $this->swipe_cards[] = $swipeCard;

        return $this;
    }

    /**
     * Remove swipeCard.
     *
     * @return bool TRUE if this collection contained the specified element, FALSE otherwise
     */
    public function removeSwipeCard(SwipeCard $swipeCard)
    {
        return $this->swipe_cards->removeElement($swipeCard);
    }

    /**
     * Get swipeCards.
     *
     * @return Collection
     */
    public function getSwipeCards()
    {
        return $this->swipe_cards;
    }

    /**
     * Get enabled swipeCards.
     *
     * @return Collection
     */
    public function getEnabledSwipeCards()
    {
        return $this->swipe_cards->filter(function ($card) {
            return $card->getEnable();
        });
    }

    /**
     * @return Membership
     */
    public function getMembership()
    {
        return $this->membership;
    }

    /**
     * @param mixed $membership
     */
    public function setMembership($membership)
    {
        $this->membership = $membership;
    }

    /**
     * @return null|Address
     */
    public function getAddress()
    {
        return $this->address;
    }

    /**
     * @param mixed $address
     */
    public function setAddress($address)
    {
        $this->address = $address;
    }

    public function isFlying(): ?bool
    {
        return $this->flying;
    }

    public function setFlying(?bool $flying): void
    {
        $this->flying = $flying;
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
     * Detect new beneficiaries: a beneficiary is no longer new once they have BOTH
     * at least $minMonths months of seniority AND at least $minShifts shifts done.
     *
     * Seniority is computed from the creation date of the beneficiary (see getSeniorityReachedAt()).
     * A shift is "done" when it was validated (card reader) or, when the card reader
     * is not used to validate shifts ($onlyCarriedOut = false), when it is already over.
     *
     * TODO: look at registration data instead of the creation date?
     *
     * @param int                     $minMonths      months of seniority needed
     * @param int                     $minShifts      number of done shifts needed
     * @param bool                    $onlyCarriedOut count only validated shifts (otherwise: shifts already over)
     * @param null|\DateTimeInterface $now            reference date (defaults to now)
     *
     * @return bool
     */
    public function isNew(int $minMonths, int $minShifts, bool $onlyCarriedOut = true, ?\DateTimeInterface $now = null)
    {
        $now ??= new \DateTime();

        if ($this->getSeniorityReachedAt($minMonths) > $now) {
            return true;
        }

        if ($minShifts <= 0) {
            return false;
        }

        $criteria = Criteria::create()->setMaxResults($minShifts);
        if ($onlyCarriedOut) {
            $criteria->where(Criteria::expr()->eq('wasCarriedOut', true));
        } else {
            $criteria->where(Criteria::expr()->lt('end', $now));
        }

        return $this->shifts->matching($criteria)->count() < $minShifts;
    }

    /**
     * When the beneficiary stopped being new (see isNew()): the later of the date
     * the seniority is reached and the end of the $minShifts-th done shift.
     * Null while the beneficiary is still new.
     *
     * @param bool $onlyCarriedOut count only validated shifts (otherwise: shifts already over)
     */
    public function getNoLongerNewAt(int $minMonths, int $minShifts, bool $onlyCarriedOut = true, ?\DateTimeInterface $now = null): ?\DateTimeInterface
    {
        $now ??= new \DateTime();
        if ($this->isNew($minMonths, $minShifts, $onlyCarriedOut, $now)) {
            return null;
        }

        $at = $this->getSeniorityReachedAt($minMonths);
        if ($minShifts <= 0) {
            return $at;
        }

        $done = $this->shifts->filter(function (Shift $shift) use ($onlyCarriedOut, $now): bool {
            return $onlyCarriedOut ? $shift->getWasCarriedOut() : $shift->getEnd() < $now;
        })->toArray();
        usort($done, function (Shift $a, Shift $b): int {
            return $a->getEnd() <=> $b->getEnd();
        });
        $nth = $done[$minShifts - 1]->getEnd();

        return $nth > $at ? $nth : $at;
    }

    public function getNoLongerNewMailSentAt(): ?\DateTime
    {
        return $this->noLongerNewMailSentAt;
    }

    public function setNoLongerNewMailSentAt(?\DateTime $sentAt): self
    {
        $this->noLongerNewMailSentAt = $sentAt;

        return $this;
    }

    /**
     * Date at which the beneficiary reaches $minMonths months of seniority: the creation
     * date plus $minMonths months. A day missing from the target month falls back to the
     * last day of that month (created on 30 Nov + 3 months = 28 Feb, never 2 March).
     * Computed forward from the creation date, so the result never changes over time
     * (no flickering of the "new" status around the end of a month).
     */
    private function getSeniorityReachedAt(int $minMonths): \DateTimeInterface
    {
        $reachedAt = clone $this->createdAt;

        $day = (int) $reachedAt->format('j');
        $reachedAt->modify('first day of +' . max(0, $minMonths) . ' months');

        return $reachedAt->setDate(
            (int) $reachedAt->format('Y'),
            (int) $reachedAt->format('n'),
            min($day, (int) $reachedAt->format('t'))
        );
    }
}
