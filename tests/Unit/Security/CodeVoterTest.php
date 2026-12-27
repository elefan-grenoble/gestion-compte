<?php

namespace App\Tests\Unit\Security;

use App\Entity\Code;
use App\Entity\User;
use App\Security\CodeVoter;
use App\Service\ShiftService;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Who sees the current code of the shop door: its registrar, the admins and
 * the members who are on shift (or about to be), beginners excepted.
 *
 * @internal
 */
class CodeVoterTest extends TestCase
{
    /** @var MockObject&ShiftService */
    private $shiftService;

    protected function setUp(): void
    {
        $this->shiftService = $this->createMock(ShiftService::class);
    }

    public function testAMemberOnShiftSeesTheCodeAndTheWindowIsTheRestOfTheDayPlusTwoHoursBackAndOneHourAhead(): void
    {
        $member = BeneficiaryBuilder::aBeneficiary()->build()->getUser();
        $this->shiftService->method('isBeginner')->willReturn(false);
        $window = null;
        $this->shiftService->method('isBeneficiaryHasShifts')->willReturnCallback(function ($beneficiary, \DateTime $startAfter, \DateTime $startBefore, \DateTime $endAfter) use (&$window, $member) {
            $window = [$beneficiary === $member->getBeneficiary(), $startAfter, $startBefore, $endAfter];

            return true;
        });
        $before = time();

        $vote = $this->vote($member, $this->anOtherUsersCode(), CodeVoter::VIEW);

        $after = time();
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $vote);
        $this->assertTrue($window[0]);
        $this->assertSame('23:59:59', $window[1]->format('H:i:s'));
        // "yesterday" as seen before or after the vote: they differ when the test runs across midnight
        $this->assertContains($window[1]->format('Y-m-d'), [date('Y-m-d', strtotime('yesterday', $before)), date('Y-m-d', strtotime('yesterday', $after))]);
        $this->assertEqualsWithDelta($after + 3600, $window[2]->getTimestamp(), ($after - $before) + 1); // shifts starting up to one hour ahead
        $this->assertEqualsWithDelta($after - 7200, $window[3]->getTimestamp(), ($after - $before) + 1); // shifts ended up to two hours ago
    }

    public function testAMemberWithNoShiftInTheWindowDoesNotSeeTheCode(): void
    {
        $this->shiftService->method('isBeginner')->willReturn(false);
        $this->shiftService->method('isBeneficiaryHasShifts')->willReturn(false);

        $vote = $this->vote(BeneficiaryBuilder::aBeneficiary()->build()->getUser(), $this->anOtherUsersCode(), CodeVoter::VIEW);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public function testABeginnerNeverSeesTheCodeEvenOnShift(): void
    {
        $this->shiftService->method('isBeginner')->willReturn(true);
        $this->shiftService->expects($this->never())->method('isBeneficiaryHasShifts');

        $vote = $this->vote(BeneficiaryBuilder::aBeneficiary()->build()->getUser(), $this->anOtherUsersCode(), CodeVoter::VIEW);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public function testTheRegistrarSeesHisCodeWithoutAnyShift(): void
    {
        $user = BeneficiaryBuilder::aBeneficiary()->build()->getUser();
        $code = $this->createMock(Code::class);
        $code->method('getId')->willReturn(7);
        $code->method('getRegistrar')->willReturn($user);
        $this->shiftService->expects($this->never())->method('isBeneficiaryHasShifts');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $code, CodeVoter::VIEW));
    }

    public function testACodeThatIsNotSavedYetIsSeenByNobodyButAdmins(): void
    {
        $user = BeneficiaryBuilder::aBeneficiary()->build()->getUser();
        $unsaved = $this->createMock(Code::class);
        $unsaved->method('getId')->willReturn(null);
        $unsaved->method('getRegistrar')->willReturn($user);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $unsaved, CodeVoter::VIEW));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $unsaved, CodeVoter::VIEW, ['ROLE_ADMIN']));
    }

    public function testAnAccountWithoutBeneficiaryDoesNotSeeTheCode(): void
    {
        $vote = $this->vote(new User(), $this->anOtherUsersCode(), CodeVoter::VIEW);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @dataProvider actionsOfAdmins
     */
    public function testAnAdminSeesAndClosesTheCodeWithoutBeingOnShift(string $action): void
    {
        $this->shiftService->expects($this->never())->method('isBeneficiaryHasShifts');

        $vote = $this->vote(BeneficiaryBuilder::aBeneficiary()->build()->getUser(), $this->anOtherUsersCode(), $action, ['ROLE_ADMIN']);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $vote);
    }

    /**
     * @return array<string, array{string}>
     */
    public function actionsOfAdmins(): array
    {
        return ['view' => [CodeVoter::VIEW], 'close' => [CodeVoter::CLOSE]];
    }

    public function testNobodyButTheSuperAdminDeletesACode(): void
    {
        $user = BeneficiaryBuilder::aBeneficiary()->build()->getUser();

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $this->anOtherUsersCode(), CodeVoter::DELETE, ['ROLE_ADMIN']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $this->anOtherUsersCode(), CodeVoter::DELETE, ['ROLE_SUPER_ADMIN']));
    }

    private function anOtherUsersCode(): Code
    {
        $code = $this->createMock(Code::class);
        $code->method('getId')->willReturn(7);
        $code->method('getRegistrar')->willReturn(new User());

        return $code;
    }

    /**
     * @param string[] $roles
     */
    private function vote(User $user, Code $code, string $attribute, array $roles = []): int
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $manager = $this->createMock(AccessDecisionManagerInterface::class);
        $manager->method('decide')->willReturnCallback(function ($token, array $attributes) use ($roles) {
            return [] !== array_intersect($attributes, $roles) || in_array('ROLE_SUPER_ADMIN', $roles, true);
        });
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with('shift_service')->willReturn($this->shiftService);

        return (new CodeVoter($container, $manager))->vote($token, $code, [$attribute]);
    }
}
