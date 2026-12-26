<?php

namespace App\Security;

use App\Entity\Formation;
use App\Entity\User;
use App\Security\Permission\PermissionResolver;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Nobody gets more rights than they have: giving a formation, or logging in
 * as a member, needs the permission to do so, and every permission that the
 * formation, or the member, has.
 *
 * @extends Voter<string, Formation|User>
 */
class EscalationVoter extends Voter
{
    /** Give a Formation to a member. */
    public const GIVE_FORMATION = 'GIVE_FORMATION';

    /** Log in as a User (switch_user in config/packages/security.yaml). */
    public const IMPERSONATE = 'IMPERSONATE';

    private AccessDecisionManagerInterface $decisionManager;
    private PermissionResolver $resolver;

    public function __construct(AccessDecisionManagerInterface $decisionManager, PermissionResolver $resolver)
    {
        $this->decisionManager = $decisionManager;
        $this->resolver = $resolver;
    }

    protected function supports($attribute, $subject)
    {
        return (self::GIVE_FORMATION === $attribute && $subject instanceof Formation)
            || (self::IMPERSONATE === $attribute && $subject instanceof User);
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token)
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        $permission = self::GIVE_FORMATION === $attribute ? 'formation.assign' : 'member.impersonate';
        if (!$this->decisionManager->decide($token, [$permission])) {
            return false;
        }

        $mine = $this->resolver->resolve(array_merge($user->getRoles(), $token->getRoleNames()));

        return [] === array_diff($this->resolver->resolve((array) $subject->getRoles()), $mine);
    }
}
