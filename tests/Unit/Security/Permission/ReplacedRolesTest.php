<?php

namespace App\Tests\Unit\Security\Permission;

use App\Entity\User;
use App\Security\Permission\PermissionCatalog;
use App\Security\Permission\PermissionResolver;
use App\Security\Permission\PseudoFormations;
use App\Service\BeneficiaryService;
use App\Service\ShiftService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Yaml\Yaml;

/**
 * A check on a former role, replaced by a check on a permission, keeps the same
 * rights: the permission is given by exactly the former roles that reach the
 * role it replaces, and by no pseudo-formation; or, for ROLE_USER, by the
 * pseudo-formation that every account is in.
 *
 * @internal
 */
class ReplacedRolesTest extends TestCase
{
    /**
     * Permission => the former role whose checks it replaces.
     */
    private const REPLACED = [
        'admin.access' => 'ROLE_ADMIN_PANEL',
        'member.view' => 'ROLE_USER_VIEWER',
        'member.notes.edit' => 'ROLE_USER_VIEWER',
        'member.create' => 'ROLE_USER_VIEWER',
        'member.lateness.view' => 'ROLE_USER_VIEWER',
        'member.list' => 'ROLE_USER_MANAGER',
        'member.edit' => 'ROLE_USER_MANAGER',
        'member.status.edit' => 'ROLE_USER_MANAGER',
        'member.exemption.edit' => 'ROLE_USER_MANAGER',
        'member.badge.edit' => 'ROLE_USER_MANAGER',
        'member.registration.edit' => 'ROLE_USER_MANAGER',
        'member.followup.view' => 'ROLE_USER_MANAGER',
        'mail.send' => 'ROLE_USER_MANAGER',
        'member.timelog.edit' => 'ROLE_SHIFT_MANAGER',
        'shift.admin.view' => 'ROLE_SHIFT_MANAGER',
        'shift.edit' => 'ROLE_SHIFT_MANAGER',
        'shift.book.edit' => 'ROLE_SHIFT_MANAGER',
        'shift.freelog.view' => 'ROLE_SHIFT_MANAGER',
        'period.edit' => 'ROLE_SHIFT_MANAGER',
        'shift.delete' => 'ROLE_ADMIN',
        'period.delete' => 'ROLE_ADMIN',
        'period.generate' => 'ROLE_ADMIN',
        'job.edit' => 'ROLE_ADMIN',
        'exemption_reason.edit' => 'ROLE_ADMIN',
        'member.export' => 'ROLE_USER_MANAGER',
        'mail.history.view' => 'ROLE_USER_MANAGER',
        'mail.template.view' => 'ROLE_PROCESS_MANAGER',
        'mail.template.create' => 'ROLE_PROCESS_MANAGER',
        'mail.template.edit' => 'ROLE_ADMIN',
        'event.view' => 'ROLE_PROCESS_MANAGER',
        'event.edit' => 'ROLE_PROCESS_MANAGER',
        'process_update.edit' => 'ROLE_PROCESS_MANAGER',
        'content.edit' => 'ROLE_PROCESS_MANAGER',
        'opening_hours.kind.edit' => 'ROLE_PROCESS_MANAGER',
        'event.delete' => 'ROLE_ADMIN',
        'opening_hours.edit' => 'ROLE_ADMIN',
        'social_network.edit' => 'ROLE_ADMIN',
        'event.proxy.edit' => 'ROLE_SUPER_ADMIN',
        'helloasso.view' => 'ROLE_FINANCE_MANAGER',
        'helloasso.edit' => 'ROLE_FINANCE_MANAGER',
        'registration.view' => 'ROLE_FINANCE_MANAGER',
        'registration.edit' => 'ROLE_FINANCE_MANAGER',
        'code.edit' => 'ROLE_ADMIN',
        'commission.view' => 'ROLE_ADMIN',
        'commission.edit' => 'ROLE_ADMIN',
        'commission.members.edit' => 'ROLE_SUPER_ADMIN',
        'member.history.view' => 'ROLE_ADMIN',
        'member.notes.others.edit' => 'ROLE_ADMIN',
        'member.notes.delete' => 'ROLE_USER_MANAGER',
        'member.badge.delete' => 'ROLE_ADMIN',
        'formation.view' => 'ROLE_ADMIN',
        'formation.edit' => 'ROLE_ADMIN',
        'formation.assign' => 'ROLE_USER_MANAGER',
        'member.impersonate' => 'ROLE_ADMIN',
    ];

    /**
     * The permissions that replace ROLE_USER: the pseudo-formation "Membre",
     * which every account is in, gives them.
     */
    private const EVERY_MEMBER = ['period.view', 'shift.own.free'];

    private RoleHierarchy $hierarchy;
    private PermissionResolver $resolver;

    protected function setUp(): void
    {
        $hierarchy = Yaml::parseFile(dirname(__DIR__, 4) . '/config/packages/security.yaml')['security']['role_hierarchy'];
        $this->hierarchy = new RoleHierarchy(array_map(static function ($roles): array {
            return (array) $roles;
        }, $hierarchy));
        $this->resolver = new PermissionResolver($this->hierarchy);
    }

    /**
     * @dataProvider replacedRoles
     */
    public function testThePermissionIsGivenByTheSameFormerRoles(string $permission, string $replaced): void
    {
        foreach ($this->formerRoles() as $role) {
            $this->assertSame(
                in_array($replaced, $this->hierarchy->getReachableRoleNames([$role]), true),
                $this->resolver->grants([$role], $permission),
                $role
            );
        }
        foreach (PermissionCatalog::PSEUDO_FORMATIONS as $pseudoFormation => $definition) {
            $this->assertNotContains($permission, $this->resolver->pseudoFormation($pseudoFormation), $definition['label']);
        }
    }

    public function replacedRoles(): array
    {
        $cases = [];
        foreach (self::REPLACED as $permission => $replaced) {
            $cases[$permission] = [$permission, $replaced];
        }

        return $cases;
    }

    public function testEveryAccountHasThePermissionsThatReplaceRoleUser(): void
    {
        $pseudoFormations = new PseudoFormations($this->createMock(ShiftService::class), $this->createMock(BeneficiaryService::class));
        $this->assertTrue($pseudoFormations->isIn(PermissionCatalog::MEMBER, new User()));
        foreach (self::EVERY_MEMBER as $permission) {
            $this->assertContains($permission, $this->resolver->pseudoFormation(PermissionCatalog::MEMBER), $permission);
        }
    }

    /**
     * @return string[]
     */
    private function formerRoles(): array
    {
        $roles = ['ROLE_USER'];
        foreach (Yaml::parseFile(dirname(__DIR__, 4) . '/config/packages/security.yaml')['security']['role_hierarchy'] as $role => $reached) {
            $roles[] = $role;
        }

        return $roles;
    }
}
