<?php

namespace App\Tests\Functional\Security;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\User;
use App\Security\PermissionVoter;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * The pseudo-formations: "Tous les membres" for every member, "En créneau"
 * during the shift of the member.
 *
 * @internal
 */
class PermissionVoterTest extends FunctionalTestCase
{
    public function testEveryMemberHasThePermissionsOfAllMembers(): void
    {
        $member = $this->member('Hugo', 'Toutlemonde');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($member, 'period.view'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($member, 'member.list'));
    }

    public function testAMemberSeesTheCodeDuringTheirShiftOnly(): void
    {
        $onShift = $this->member('Emma', 'Encreneau');
        $this->shift($onShift->getBeneficiary(), '-10 days'); // no longer a beginner
        $this->shift($onShift->getBeneficiary(), '+30 minutes');

        $later = $this->member('Fanny', 'Plustard');
        $this->shift($later->getBeneficiary(), '-10 days');
        $this->shift($later->getBeneficiary(), '+3 hours');

        $beginner = $this->member('Gaby', 'Nouveau');
        $this->shift($beginner->getBeneficiary(), '+30 minutes');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($onShift, 'code.view'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($onShift, 'code.edit'), 'only the permissions of "En créneau"');
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($later, 'code.view'), 'more than 1 h before the shift');
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($beginner, 'code.view'), 'not for a beginner');
    }

    public function testAFormationGivesTheCodeAtAnyTime(): void
    {
        $member = $this->member('Inès', 'Toujours');
        $formation = new Formation();
        $formation->setName('formation-' . uniqid());
        $formation->setRoles(['code.view']);
        $member->getBeneficiary()->addFormation($formation);
        static::persist($formation, $member->getBeneficiary());

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($member, 'code.view'));
    }

    private function member(string $firstname, string $lastname): User
    {
        $user = UserBuilder::aUser()->build();
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname)->withUser($user)->build();
        static::persist(MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build());

        return $user;
    }

    private function shift(Beneficiary $beneficiary, string $start): void
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->bookedBy($beneficiary)->build();
        static::persist($shift->getJob(), $shift);
    }

    private function vote(User $user, string $permission): int
    {
        $token = new UsernamePasswordToken($user, null, 'main', $user->getRoles());

        return static::$container->get(PermissionVoter::class)->vote($token, null, [$permission]);
    }
}
