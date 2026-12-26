<?php

namespace App\Tests\Functional\Security;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\User;
use App\Security\Permission\PermissionCatalog;
use App\Security\Permission\PseudoFormations;
use App\Security\PermissionVoter;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Component\Security\Core\Authentication\Token\AnonymousToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * The pseudo-formations: "Public", "Membre", "Membre non nouveau", "En créneau".
 *
 * @internal
 */
class PermissionVoterTest extends FunctionalTestCase
{
    public function testAVisitorHasThePermissionsOfPublic(): void
    {
        $visitor = new AnonymousToken('secret', 'anon.');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->voteFor($visitor, 'widget.view'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voteFor($visitor, 'period.view'));
    }

    public function testEveryMemberHasThePermissionsOfPublicAndMembre(): void
    {
        $member = $this->member('Hugo', 'Toutlemonde');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($member, 'widget.view'));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($member, 'period.view'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($member, 'member.list'));
    }

    public function testAMemberSeesTheCodeDuringTheirShiftOnly(): void
    {
        $onShift = $this->member('Emma', 'Encreneau');
        $this->shift($onShift->getBeneficiary(), '+30 minutes'); // their first shift: only the time counts

        $later = $this->member('Fanny', 'Plustard');
        $this->shift($later->getBeneficiary(), '+3 hours');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($onShift, 'code.view'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($onShift, 'code.edit'), 'only the permissions of "En créneau"');
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($later, 'code.view'), 'more than 1 h before the shift');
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

    public function testAMemberIsNoLongerNewAfterTheMonthsAndTheShiftsOfTheStatus(): void
    {
        $pseudoFormations = $this->service(PseudoFormations::class);

        $new = $this->member('Jade', 'Nouvelle');
        $this->assertFalse($pseudoFormations->isIn(PermissionCatalog::NOT_NEW, $new));

        // BENEFICIARY_NEW_MIN_MONTHS=3 and BENEFICIARY_NEW_MIN_SHIFTS=3 in .env.test
        $former = $this->member('Karim', 'Ancien', new \DateTime('-1 year'));
        foreach (['-30 days', '-20 days', '-10 days'] as $start) {
            $this->shift($former->getBeneficiary(), $start, true);
        }
        $this->assertTrue($pseudoFormations->isIn(PermissionCatalog::NOT_NEW, $former));

        $this->assertFalse($pseudoFormations->isIn(PermissionCatalog::NOT_NEW, null), 'not for a visitor');
    }

    private function member(string $firstname, string $lastname, ?\DateTime $createdAt = null): User
    {
        $user = UserBuilder::aUser()->build();
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname)->withUser($user)->build();
        if ($createdAt) {
            // no setter: set once, on creation (see Beneficiary::setCreatedAtValue())
            $property = new \ReflectionProperty(Beneficiary::class, 'createdAt');
            $property->setAccessible(true);
            $property->setValue($beneficiary, $createdAt);
        }
        static::persist(MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build());

        return $user;
    }

    private function shift(Beneficiary $beneficiary, string $start, bool $carriedOut = false): void
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->bookedBy($beneficiary)->carriedOut($carriedOut)->build();
        static::persist($shift->getJob(), $shift);
    }

    private function vote(User $user, string $permission): int
    {
        return $this->voteFor(new UsernamePasswordToken($user, null, 'main', $user->getRoles()), $permission);
    }

    private function voteFor(TokenInterface $token, string $permission): int
    {
        return $this->service(PermissionVoter::class)->vote($token, null, [$permission]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        static::entityManager(); // boots the kernel if needed

        return static::$container->get($class);
    }
}
