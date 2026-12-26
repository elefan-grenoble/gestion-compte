<?php

// src/App/Security/UserVoter.php

namespace App\Security;

use App\Helper\PlaceIP;
use App\Entity\User;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class UserVoter extends Voter
{
    public const ACCESS_TOOLS = 'access_tools';
    public const CARD_READER = 'card_reader';
    public const CREATE = 'create';
    public const VIEW = 'view';
    public const EDIT = 'edit';
    public const CLOSE = 'close';
    public const FREEZE = 'freeze';
    public const FREEZE_CHANGE = 'freeze_change';
    public const ROLE_REMOVE = 'role_remove';
    public const ROLE_ADD = 'role_add';
    public const ANNOTATE = 'annotate';

    /**
     * The permission that lets act on any account, by attribute
     * (each one given by the same former roles as ROLE_USER_MANAGER, or ROLE_USER_VIEWER for view and annotate).
     */
    private const PERMISSIONS = [
        self::VIEW => 'member.view',
        self::ANNOTATE => 'member.notes.edit',
        self::EDIT => 'member.edit',
        self::CLOSE => 'member.status.edit',
        self::FREEZE => 'member.status.edit',
        self::FREEZE_CHANGE => 'member.status.edit',
        self::CREATE => 'member.registration.edit',
        self::ACCESS_TOOLS => 'member.registration.edit',
        // to change with the roles
        self::ROLE_ADD => 'ROLE_USER_MANAGER',
        self::ROLE_REMOVE => 'ROLE_USER_MANAGER',
        // granted below to anyone logged in anyway
        self::CARD_READER => 'ROLE_USER_MANAGER',
    ];

    private $decisionManager;
    private $container;

    public function __construct(ContainerInterface $container, AccessDecisionManagerInterface $decisionManager)
    {
        $this->container = $container;
        $this->decisionManager = $decisionManager;
    }

    protected function supports($attribute, $subject)
    {
        // if the attribute isn't one we support, return false
        if (!in_array($attribute, [self::VIEW, self::EDIT, self::CLOSE, self::ROLE_REMOVE, self::ROLE_ADD, self::FREEZE, self::FREEZE_CHANGE, self::CREATE, self::ANNOTATE, self::ACCESS_TOOLS, self::CARD_READER])) {
            return false;
        }

        // only vote on Post objects inside this voter
        if (!$subject instanceof User && $attribute != self::CARD_READER) {
            return false;
        }

        return true;
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token)
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            if ($attribute == self::CARD_READER) {
                return $this->container->get(PlaceIP::class)->isLocationOk();
            }

            // the user must be logged in; if not, deny access
            return false;
        }

        if ($this->container->getParameter('oidc_enable')) {
            return false;
        }

        $permission = self::PERMISSIONS[$attribute];

        // ROLE_SUPER_ADMIN can do anything! The power!
        if ($this->decisionManager->decide($token, ['ROLE_SUPER_ADMIN'])) {
            return true;
        }
        // the permission to do it on any account
        if ($this->decisionManager->decide($token, [$permission])) {
            return true;
        }

        // you know $subject is a Post object, thanks to supports
        switch ($attribute) {
            case self::CARD_READER: // for all
                return true;

            case self::ACCESS_TOOLS:
            case self::CREATE:
                return $this->container->get(PlaceIP::class)->isLocationOk();

            case self::VIEW:
            case self::ANNOTATE:
                return $this->canView($subject, $token, $permission);

            case self::FREEZE_CHANGE:
                if ($subject === $user) {
                    return true;
                }

                // no break
            case self::FREEZE:
            case self::CLOSE:
            case self::ROLE_ADD:
            case self::ROLE_REMOVE:
            case self::EDIT:
                return $this->canEdit($subject, $token, $permission);
        }

        throw new \LogicException('This code should not be reached!');
    }

    private function canView(User $subject, TokenInterface $token, string $permission)
    {
        // if they can edit, they can view
        if ($this->canEdit($subject, $token, 'member.edit')) {
            return true;
        }
        if ($this->decisionManager->decide($token, [$permission])) {
            return true;
        }

        return false;
    }

    private function canEdit(User $subject, TokenInterface $token, string $permission)
    {
        $user = $token->getUser();

        if ($this->container->get(PlaceIP::class)->isLocationOk()) {
            if ($this->decisionManager->decide($token, [$permission])) {
                return true;
            }
            if ($subject->getId() === $user->getId()) {
                return true;
            }

            return false;
        }

        return false;

    }
}
