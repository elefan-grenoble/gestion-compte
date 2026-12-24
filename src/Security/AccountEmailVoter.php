<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Who may change the email of an account: its owner, or somebody who already
 * has every role of that account.
 *
 * The password reset link goes to this email: changing it is enough to take
 * the account over, whatever the right to edit the member it belongs to.
 *
 * @extends Voter<string, User>
 */
class AccountEmailVoter extends Voter
{
    public const EDIT_EMAIL = 'edit_account_email';

    /** @var RoleHierarchyInterface */
    private $roleHierarchy;

    public function __construct(RoleHierarchyInterface $roleHierarchy)
    {
        $this->roleHierarchy = $roleHierarchy;
    }

    protected function supports($attribute, $subject): bool
    {
        return self::EDIT_EMAIL === $attribute && $subject instanceof User;
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        if ($user->getId() === $subject->getId()) {
            return true;
        }

        $mine = $this->roleHierarchy->getReachableRoleNames($token->getRoleNames());
        // some roles are outside the hierarchy of the super admin (ROLE_OAUTH_LOGIN)
        if (in_array('ROLE_SUPER_ADMIN', $mine, true)) {
            return true;
        }

        // User::getRoles() includes the roles given by the formations
        return [] === array_diff($this->roleHierarchy->getReachableRoleNames($subject->getRoles()), $mine);
    }
}
