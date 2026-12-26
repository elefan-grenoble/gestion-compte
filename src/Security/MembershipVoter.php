<?php

// src/App/Security/UserVoter.php

namespace App\Security;

use App\Helper\PlaceIP;
use App\Entity\Membership;
use App\Entity\User;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class MembershipVoter extends Voter
{
    public const ACCESS_TOOLS = 'access_tools';
    public const CREATE = 'create';
    public const VIEW = 'view';
    public const EDIT = 'edit';
    public const BOOK = 'book';
    public const OPEN = 'open';
    public const CLOSE = 'close';
    public const FREEZE = 'freeze';
    public const FREEZE_CHANGE = 'freeze_change';
    public const FLYING = 'flying';
    public const ROLE_REMOVE = 'role_remove';
    public const ROLE_ADD = 'role_add';
    public const ANNOTATE = 'annotate';
    public const BENEFICIARY_ADD = 'beneficiary_add';

    private $decisionManager;
    private $container;

    /** @var MembershipEditToken */
    private $editToken;

    public function __construct(ContainerInterface $container, AccessDecisionManagerInterface $decisionManager, MembershipEditToken $editToken)
    {
        $this->container = $container;
        $this->decisionManager = $decisionManager;
        $this->editToken = $editToken;
    }

    protected function supports($attribute, $subject)
    {
        // if the attribute isn't one we support, return false
        if (!in_array(
            $attribute,
            [
                self::VIEW,
                self::EDIT,
                self::BOOK,
                self::OPEN,
                self::CLOSE,
                self::ROLE_REMOVE,
                self::ROLE_ADD,
                self::FREEZE,
                self::FREEZE_CHANGE,
                self::FLYING,
                self::CREATE,
                self::ANNOTATE,
                self::ACCESS_TOOLS,
                self::BENEFICIARY_ADD]
        )) {
            return false;
        }

        // only vote on Post objects inside this voter
        if (!$subject instanceof Membership) {
            return false;
        }

        return true;
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token)
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            // the user must be logged in; if not, deny access
            return false;
        }

        if (!$this->container->getParameter('oidc_enable')) {
            // ROLE_SUPER_ADMIN can do anything! The power!
            if ($this->decisionManager->decide($token, ['ROLE_SUPER_ADMIN'])) {
                return true;
            }
            // on user ROLE_ADMIN can do anything! The power!
            if ($this->decisionManager->decide($token, ['ROLE_ADMIN'])) {
                return true;
            }
            // on user ROLE_USER_MANAGER can do anything! The power!
            if ($this->decisionManager->decide($token, ['ROLE_USER_MANAGER'])) {
                return true;
            }
        }

        // you know $subject is a Post object, thanks to supports
        switch ($attribute) {
            case self::ACCESS_TOOLS:
            case self::BENEFICIARY_ADD:
            case self::CREATE:
                return $this->container->get(PlaceIP::class)->isLocationOk();

            case self::VIEW:
            case self::ANNOTATE:
                return $this->canView($subject, $token);

            case self::BOOK:
            case self::FREEZE_CHANGE:
                if ($user->getBeneficiary() && $user->getBeneficiary()->getMembership() === $subject) {
                    return true;
                }

                // no break
            case self::FREEZE:
            case self::OPEN:
            case self::CLOSE:
            case self::ROLE_ADD:
            case self::ROLE_REMOVE:
            case self::EDIT:
                return $this->canEdit($subject, $token);

            case self::FLYING:
                return $this->canEdit($subject, $token);
        }

        throw new \LogicException('This code should not be reached!');
    }

    private function canView(Membership $subject, TokenInterface $token)
    {
        // if they can edit, they can view
        if ($this->canEdit($subject, $token)) {
            return true;
        }

        if ($this->decisionManager->decide($token, ['ROLE_USER_VIEWER'])) {
            return true;
        }

        return false;
    }

    private function canEdit(Membership $subject, TokenInterface $token)
    {
        if ($this->container->getParameter('oidc_enable')) {
            return false;
        }

        $user = $token->getUser();

        if ($user->getBeneficiary()->getMembership()->getId() === $subject->getId()) { // beneficiaries can edit there own membership
            return true;
        }

        if ($this->decisionManager->decide($token, ['ROLE_USER_MANAGER'])) {
            return true;
        }

        // a membership opened through /member/edit: the token is only valid in the session that opened it
        $request = $this->container->get('request_stack')->getCurrentRequest();
        if (null !== $request && $user instanceof User && $this->editToken->isValid($subject, $user, $request->get('token'))) {
            return true;
        }

        return false;
    }
}
