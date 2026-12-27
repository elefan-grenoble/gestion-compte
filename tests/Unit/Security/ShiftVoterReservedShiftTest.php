<?php

namespace App\Tests\Unit\Security;

use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Entity\User;
use App\Security\ShiftVoter;
use App\Service\ShiftService;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Accepting or rejecting a reserved shift: logged in as the member the shift
 * was reserved for, or as someone who manages the shifts. The link of the
 * mail carries no token: it leads to the login page.
 *
 * @internal
 */
class ShiftVoterReservedShiftTest extends TestCase
{
    /**
     * @dataProvider answers
     */
    public function testTheLinkOfTheMailAsksForALogin(string $attribute): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAs('anon.', $this->aReservedShift(), $attribute));
    }

    /**
     * @return array<string, array{string}>
     */
    public function answers(): array
    {
        return ['accept' => [ShiftVoter::ACCEPT], 'reject' => [ShiftVoter::REJECT]];
    }

    public function testALoggedInMemberAnswersOnlyForTheShiftReservedForHim(): void
    {
        $shift = $this->aReservedShift();
        $lastShifter = $shift->getLastShifter();
        $stranger = BeneficiaryBuilder::aBeneficiary()->build()->getUser();

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($this->userOf($lastShifter), $shift, ShiftVoter::ACCEPT));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($this->userOf($lastShifter), $shift, ShiftVoter::REJECT));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAs($stranger, $shift, ShiftVoter::ACCEPT));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAs($stranger, $shift, ShiftVoter::REJECT));
    }

    public function testShiftManagersAnswerForAnyone(): void
    {
        $shift = $this->aReservedShift();
        $manager = BeneficiaryBuilder::aBeneficiary()->build()->getUser();

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($manager, $shift, ShiftVoter::REJECT, ['ROLE_SHIFT_MANAGER']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($manager, $shift, ShiftVoter::ACCEPT, ['ROLE_ADMIN']));
    }

    private function aReservedShift(): Shift
    {
        $lastShifter = BeneficiaryBuilder::aBeneficiary()->build();
        $idOfLastShifter = new \ReflectionProperty(Beneficiary::class, 'id');
        $idOfLastShifter->setAccessible(true);
        $idOfLastShifter->setValue($lastShifter, 42);

        $shift = $this->createMock(Shift::class);
        $shift->method('getId')->willReturn(5);
        $shift->method('getLastShifter')->willReturn($lastShifter);

        return $shift;
    }

    private function userOf(Beneficiary $beneficiary): User
    {
        return $beneficiary->getUser();
    }

    /**
     * @param string|User $user  'anon.' for someone who is not logged in
     * @param string[]    $roles
     */
    private function voteAs($user, Shift $shift, string $attribute, array $roles = []): int
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn($this->createMock(ShiftService::class));
        $manager = $this->createMock(AccessDecisionManagerInterface::class);
        $manager->method('decide')->willReturnCallback(function ($token, array $attributes) use ($roles) {
            return [] !== array_intersect($attributes, $roles);
        });
        $tokenOfTheUser = $this->createMock(TokenInterface::class);
        $tokenOfTheUser->method('getUser')->willReturn($user);

        return (new ShiftVoter($container, $manager))->vote($tokenOfTheUser, $shift, [$attribute]);
    }
}
