<?php

// src/App/Security/ShiftVoter.php

namespace App\Security;

use App\Entity\Shift;
use App\Entity\User;
use App\Service\ShiftService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ShiftVoter extends Voter
{
    public const BOOK = 'book';
    public const FREE = 'free';
    public const REJECT = 'reject';
    public const ACCEPT = 'accept';
    public const LOCK = 'lock';
    public const VALIDATE = 'validate';

    /**
     * The permission that allows each action on any shift.
     */
    private const PERMISSIONS = [
        self::BOOK => 'shift.book.edit',
        self::FREE => 'shift.book.edit',
        self::REJECT => 'shift.book.edit',
        self::ACCEPT => 'shift.book.edit',
        self::VALIDATE => 'shift.book.edit',
        self::LOCK => 'shift.edit',
    ];

    private $decisionManager;
    private $container;

    /**
     * @var ShiftService
     */
    private $shiftService;

    public function __construct(ContainerInterface $container, AccessDecisionManagerInterface $decisionManager)
    {
        $this->container = $container;
        $this->decisionManager = $decisionManager;
        $this->shiftService = $container->get('shift_service');
    }

    protected function supports($attribute, $subject)
    {
        // if the attribute isn't one we support, return false
        if (!in_array($attribute, [self::BOOK, self::REJECT, self::FREE, self::ACCEPT, self::LOCK, self::VALIDATE])) {
            return false;
        }

        // only vote on Task objects inside this voter
        if (!$subject instanceof Shift) {
            return false;
        }

        return true;
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token)
    {
        $user = $token->getUser();

        // in most cases, the user must be logged in
        // exceptions for accept and reject: can be done without login
        if (!$user instanceof User) {
            if (!in_array($attribute, [self::REJECT, self::ACCEPT])) {
                return false;
            }

            $user = null;
        }

        // ROLE_SUPER_ADMIN can do anything! The power!
        if ($this->decisionManager->decide($token, ['ROLE_SUPER_ADMIN'])) {
            return true;
        }

        $shift = $subject;

        // with its permission, on any shift; else only in the cases below
        if ($this->decisionManager->decide($token, [self::PERMISSIONS[$attribute]])) {
            return true;
        }

        switch ($attribute) {
            case self::BOOK:
                return $this->shiftService->isShiftBookable($shift, $user->getBeneficiary());

            case self::FREE:
                return $this->isShifter($shift, $user) && $this->decisionManager->decide($token, ['shift.own.free']);

            case self::REJECT:
                return $this->canReject($shift, $user);

            case self::ACCEPT:
                return $this->canAccept($shift, $user);

            case self::LOCK:
            case self::VALIDATE:
                return false;
        }

        throw new \LogicException('This code should not be reached!');
    }

    private function isShifter(Shift $shift, ?User $user = null)
    {
        if ($user instanceof User) {
            return $user->getBeneficiary() === $shift->getShifter();
        }

        return false;
    }

    /**
     * Accept / Reject reserved shifts
     * We check if the user corresponds to the shift's last shifter.
     */
    private function canReject(Shift $shift, ?User $user = null)
    {
        // user is logged in: we don't check the token
        if ($user instanceof User) {
            return $user->getBeneficiary() === $shift->getLastShifter();
        }
        // the user is not logged in: we check the token
        $token = $this->container->get('request_stack')->getCurrentRequest()->get('token');
        if ($shift->getId() && $shift->getLastShifter() && $token) {
            return $token == $shift->getTmpToken($shift->getLastShifter()->getId());
        }

        return false;
    }

    private function canAccept(Shift $shift, ?User $user = null)
    {
        return $this->canReject($shift, $user);
    }
}
