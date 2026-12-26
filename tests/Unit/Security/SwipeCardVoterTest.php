<?php

namespace App\Tests\Unit\Security;

use App\Entity\Beneficiary;
use App\Entity\SwipeCard;
use App\Entity\User;
use App\Security\SwipeCardVoter;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Who may pair, see, enable, disable or delete a badge.
 *
 * @internal
 */
class SwipeCardVoterTest extends TestCase
{
    /**
     * A member may pair a badge when none of his badges is active.
     *
     * @dataProvider holdersAndTheirBadges
     *
     * @param bool[] $badges the enabled state of each badge the member already has
     */
    public function testAMemberMayPairABadgeOnlyWhenHeHasNoActiveBadge(array $badges, bool $mayPair): void
    {
        $member = $this->aMemberWithBadges($badges);
        $card = new SwipeCard();
        $card->setBeneficiary($member->getBeneficiary());

        $vote = $this->vote($member, SwipeCardVoter::PAIR, $card);

        $this->assertSame($mayPair ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @return array<string, array{bool[], bool}>
     */
    public function holdersAndTheirBadges(): array
    {
        return [
            'first badge' => [[], true],
            'only a disabled badge' => [[false], true],
            'only disabled badges' => [[false, false], true],
            'an active badge' => [[true], false],
            'an active and a disabled badge' => [[false, true], false],
        ];
    }

    /**
     * @dataProvider staffRoles
     */
    public function testStaffMayPairForAMemberWhoAlreadyHasAnActiveBadge(string $role): void
    {
        $staff = $this->aMemberWithBadges([true]);

        $vote = $this->vote($staff, SwipeCardVoter::PAIR, new SwipeCard(), [$role]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $vote);
    }

    /**
     * @return array<string, array{string}>
     */
    public function staffRoles(): array
    {
        return ['admin' => ['ROLE_ADMIN'], 'user manager' => ['ROLE_USER_MANAGER'], 'super admin' => ['ROLE_SUPER_ADMIN']];
    }

    /**
     * @dataProvider ownerOnlyActions
     */
    public function testAMemberActsOnHisOwnBadgeOnly(string $action): void
    {
        $owner = $this->aMemberWithBadges([true]);
        $card = $owner->getBeneficiary()->getSwipeCards()->first();
        $stranger = $this->aMemberWithBadges([]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($owner, $action, $card));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($stranger, $action, $card));
    }

    /**
     * @return array<string, array{string}>
     */
    public function ownerOnlyActions(): array
    {
        return ['view' => [SwipeCardVoter::VIEW], 'enable' => [SwipeCardVoter::ENABLE], 'disable' => [SwipeCardVoter::DISABLE]];
    }

    public function testOnlyStaffDeleteABadgeNotEvenItsHolder(): void
    {
        $owner = $this->aMemberWithBadges([true]);
        $card = $owner->getBeneficiary()->getSwipeCards()->first();

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($owner, SwipeCardVoter::DELETE, $card));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($owner, SwipeCardVoter::DELETE, $card, ['ROLE_USER_MANAGER']));
    }

    public function testSomeoneNotLoggedInCanDoNothing(): void
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn('anon.');

        $vote = (new SwipeCardVoter($this->decisionManagerGranting([])))->vote($token, new SwipeCard(), [SwipeCardVoter::PAIR]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @param bool[] $badges
     */
    private function aMemberWithBadges(array $badges): User
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->build();
        $cards = new ArrayCollection();
        foreach ($badges as $enabled) {
            $card = new SwipeCard();
            $card->setBeneficiary($beneficiary);
            $card->setEnable($enabled);
            $cards->add($card);
        }
        $property = new \ReflectionProperty(Beneficiary::class, 'swipe_cards');
        $property->setAccessible(true);
        $property->setValue($beneficiary, $cards);

        return $beneficiary->getUser();
    }

    /**
     * @param string[] $roles
     */
    private function vote(User $user, string $attribute, SwipeCard $card, array $roles = []): int
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return (new SwipeCardVoter($this->decisionManagerGranting($roles)))->vote($token, $card, [$attribute]);
    }

    /**
     * @param string[] $granted the roles the user holds
     */
    private function decisionManagerGranting(array $granted): AccessDecisionManagerInterface
    {
        $manager = $this->createMock(AccessDecisionManagerInterface::class);
        $manager->method('decide')->willReturnCallback(function ($token, array $attributes) use ($granted) {
            return [] !== array_intersect($attributes, $granted) || in_array('ROLE_SUPER_ADMIN', $granted, true);
        });

        return $manager;
    }
}
