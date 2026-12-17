<?php

namespace App\Security;

use App\Entity\Beneficiary;
use App\Entity\User;
use App\Security\Permission\OnShift;
use App\Security\Permission\PermissionCatalog;
use App\Security\Permission\PermissionResolver;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * is_granted('member.view'): grants the permissions of the catalog, given by
 * the formations of the member or by the former roles of the account, and
 * those of the pseudo-formation "En créneau" during the shift of the member.
 *
 * @extends Voter<string, mixed>
 */
class PermissionVoter extends Voter
{
    private PermissionResolver $resolver;

    private OnShift $onShift;

    public function __construct(PermissionResolver $resolver, OnShift $onShift)
    {
        $this->resolver = $resolver;
        $this->onShift = $onShift;
    }

    /**
     * @param mixed $attribute not always a string: is_granted() also takes expressions
     * @param mixed $subject
     */
    protected function supports($attribute, $subject)
    {
        return is_string($attribute) && PermissionCatalog::has($attribute);
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token)
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        // the account, and its formations, as reloaded on this request (getRoles() merges them)
        if ($this->resolver->grants(array_merge($user->getRoles(), $token->getRoleNames()), $attribute)) {
            return true;
        }

        /** @var null|Beneficiary $beneficiary an admin account may have none */
        $beneficiary = $user->getBeneficiary();

        return in_array($attribute, $this->resolver->onShift(), true)
            && null !== $beneficiary
            && $this->onShift->isOnShift($beneficiary);
    }
}
