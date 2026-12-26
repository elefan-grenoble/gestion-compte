<?php

namespace App\Tests\Unit\Security;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\User;
use App\Security\EscalationVoter;
use App\Security\Permission\PermissionResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Yaml\Yaml;

/**
 * @internal
 */
class EscalationVoterTest extends TestCase
{
    private PermissionResolver $resolver;

    protected function setUp(): void
    {
        $hierarchy = Yaml::parseFile(dirname(__DIR__, 3) . '/config/packages/security.yaml')['security']['role_hierarchy'];
        $this->resolver = new PermissionResolver(new RoleHierarchy(array_map(static function ($roles): array {
            return (array) $roles;
        }, $hierarchy)));
    }

    public function testAFormationIsGivenOnlyWithAllItsPermissions(): void
    {
        $manager = $this->userWith(['ROLE_USER_MANAGER']);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->give($manager, ['member.view', 'member.edit']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->give($manager, ['member.view', 'code.edit']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->give($manager, ['ROLE_ADMIN']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->give($this->userWith(['ROLE_ADMIN']), ['ROLE_ADMIN']));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->give($this->userWith(['ROLE_ADMIN']), ['ROLE_SUPER_ADMIN']));
    }

    public function testAFormationIsGivenOnlyWithThePermissionToGiveFormations(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->give($this->userWith(['ROLE_USER_VIEWER']), ['member.view']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->give($this->memberWith(['formation.assign', 'member.view']), ['member.view']));
    }

    public function testLoggingInAsAMemberNeedsAllTheirPermissions(): void
    {
        $admin = $this->userWith(['ROLE_ADMIN']);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->impersonate($admin, $this->userWith([])));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->impersonate($admin, $this->userWith(['ROLE_ADMIN'])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->impersonate($admin, $this->userWith(['ROLE_SUPER_ADMIN'])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->impersonate($this->userWith(['ROLE_USER_MANAGER']), $this->userWith([])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->impersonate($this->memberWith(['member.impersonate']), $this->memberWith(['member.view'])));
    }

    /**
     * @param string[] $roles
     */
    private function give(User $user, array $roles): int
    {
        $formation = new Formation();
        $formation->setRoles($roles);

        return $this->voter()->vote($this->tokenOf($user), $formation, [EscalationVoter::GIVE_FORMATION]);
    }

    private function impersonate(User $user, User $member): int
    {
        return $this->voter()->vote($this->tokenOf($user), $member, [EscalationVoter::IMPERSONATE]);
    }

    private function voter(): EscalationVoter
    {
        $decisionManager = $this->createMock(AccessDecisionManagerInterface::class);
        $decisionManager->method('decide')->willReturnCallback(function ($token, array $attributes): bool {
            return $this->resolver->grants($token->getUser()->getRoles(), $attributes[0]);
        });

        return new EscalationVoter($decisionManager, $this->resolver);
    }

    /**
     * @param string[] $roles
     */
    private function userWith(array $roles): User
    {
        $user = new User();
        $user->setRoles($roles);

        return $user;
    }

    /**
     * A member whose formation gives these permissions.
     *
     * @param string[] $permissions
     */
    private function memberWith(array $permissions): User
    {
        $formation = new Formation();
        $formation->setRoles($permissions);
        $beneficiary = new Beneficiary();
        $beneficiary->addFormation($formation);
        $user = new User();
        $user->setBeneficiary($beneficiary);

        return $user;
    }

    private function tokenOf(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, null, 'main', $user->getRoles());
    }
}
