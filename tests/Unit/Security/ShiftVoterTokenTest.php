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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Accepting or rejecting a reserved shift: by the link of the mail (a token,
 * no login needed) or logged in as the member the shift was reserved for.
 *
 * @internal
 */
class ShiftVoterTokenTest extends TestCase
{
    private const TOKEN = 'valid-link-token';

    /**
     * @dataProvider answers
     */
    public function testTheLinkOfTheMailAnswersWithoutLogin(string $attribute): void
    {
        $shift = $this->aReservedShift();

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAnonymously($shift, $attribute, self::TOKEN));
    }

    /**
     * @dataProvider answers
     */
    public function testAnotherTokenIsRefused(string $attribute): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAnonymously($this->aReservedShift(), $attribute, 'forged'));
    }

    /**
     * @dataProvider answers
     */
    public function testNoUsableTokenIsRefused(string $attribute): void
    {
        $shift = $this->aReservedShift();

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAnonymously($shift, $attribute, null));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAnonymously($shift, $attribute, ''));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAnonymously($shift, $attribute, '0'));
    }

    /**
     * @return array<string, array{string}>
     */
    public function answers(): array
    {
        return ['accept' => [ShiftVoter::ACCEPT], 'reject' => [ShiftVoter::REJECT]];
    }

    public function testAShiftNobodyHeldBeforeCannotBeAnsweredWithAToken(): void
    {
        $shift = $this->createMock(Shift::class);
        $shift->method('getId')->willReturn(5);
        $shift->method('getLastShifter')->willReturn(null);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAnonymously($shift, ShiftVoter::ACCEPT, self::TOKEN));
    }

    public function testTheTokenOpensNothingElse(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAnonymously($this->aReservedShift(), ShiftVoter::BOOK, self::TOKEN));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAnonymously($this->aReservedShift(), ShiftVoter::FREE, self::TOKEN));
    }

    public function testALoggedInMemberAnswersOnlyForTheShiftReservedForHim(): void
    {
        $shift = $this->aReservedShift();
        $lastShifter = $shift->getLastShifter();
        $stranger = BeneficiaryBuilder::aBeneficiary()->build()->getUser();

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($this->userOf($lastShifter), $shift, ShiftVoter::ACCEPT, self::TOKEN));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($this->userOf($lastShifter), $shift, ShiftVoter::REJECT, null));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteAs($stranger, $shift, ShiftVoter::ACCEPT, self::TOKEN));
    }

    public function testShiftManagersAnswerForAnyone(): void
    {
        $shift = $this->aReservedShift();
        $manager = BeneficiaryBuilder::aBeneficiary()->build()->getUser();

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($manager, $shift, ShiftVoter::REJECT, null, ['ROLE_SHIFT_MANAGER']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAs($manager, $shift, ShiftVoter::ACCEPT, null, ['ROLE_ADMIN']));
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
        $shift->method('getTmpToken')->willReturnCallback(function ($key = '') {
            return 42 === $key ? self::TOKEN : 'token-for-' . $key;
        });

        return $shift;
    }

    private function userOf(Beneficiary $beneficiary): User
    {
        return $beneficiary->getUser();
    }

    /**
     * @param null|string $token the token of the link
     */
    private function voteAnonymously(Shift $shift, string $attribute, ?string $token): int
    {
        return $this->voteAs('anon.', $shift, $attribute, $token);
    }

    /**
     * @param string|User $user
     * @param string[]    $roles
     */
    private function voteAs($user, Shift $shift, string $attribute, ?string $token, array $roles = []): int
    {
        $query = null === $token ? [] : ['token' => $token];
        $requests = new RequestStack();
        $requests->push(new Request($query));
        $container = $this->createMock(ContainerInterface::class);
        $services = ['shift_service' => $this->createMock(ShiftService::class), 'request_stack' => $requests];
        $container->method('get')->willReturnCallback(function (string $id) use ($services) {
            return $services[$id];
        });
        $manager = $this->createMock(AccessDecisionManagerInterface::class);
        $manager->method('decide')->willReturnCallback(function ($token, array $attributes) use ($roles) {
            return [] !== array_intersect($attributes, $roles);
        });
        $tokenOfTheUser = $this->createMock(TokenInterface::class);
        $tokenOfTheUser->method('getUser')->willReturn($user);

        return (new ShiftVoter($container, $manager))->vote($tokenOfTheUser, $shift, [$attribute]);
    }
}
