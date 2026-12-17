<?php

namespace App\Security;

use App\Entity\User;
use App\Security\Permission\PermissionCatalog;
use App\Security\Permission\PermissionResolver;
use App\Security\Permission\PseudoFormations;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * is_granted('member.view'): grants the permissions of the catalog, given by
 * the formations of the member or by the former roles of the account, and
 * those of the pseudo-formations the account, or the visitor, is in.
 *
 * @extends Voter<string, mixed>
 */
class PermissionVoter extends Voter
{
    private PermissionResolver $resolver;

    private PseudoFormations $pseudoFormations;

    public function __construct(PermissionResolver $resolver, PseudoFormations $pseudoFormations)
    {
        $this->resolver = $resolver;
        $this->pseudoFormations = $pseudoFormations;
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
        $user = $user instanceof User ? $user : null;

        // the account, and its formations, as reloaded on this request (getRoles() merges them)
        if ($user && $this->resolver->grants(array_merge($user->getRoles(), $token->getRoleNames()), $attribute)) {
            return true;
        }

        foreach (array_keys(PermissionCatalog::PSEUDO_FORMATIONS) as $pseudoFormation) {
            if (in_array($attribute, $this->resolver->pseudoFormation($pseudoFormation), true)
                && $this->pseudoFormations->isIn($pseudoFormation, $user)) {
                return true;
            }
        }

        return false;
    }
}
