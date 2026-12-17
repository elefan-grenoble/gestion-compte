<?php

namespace App\Tests\Unit\Security\Permission;

use App\Security\Permission\PermissionCatalog;
use App\Security\Permission\PermissionResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Yaml\Yaml;

/**
 * @internal
 */
class PermissionResolverTest extends TestCase
{
    private PermissionResolver $resolver;

    protected function setUp(): void
    {
        $hierarchy = Yaml::parseFile(dirname(__DIR__, 4) . '/config/packages/security.yaml')['security']['role_hierarchy'];
        $this->resolver = new PermissionResolver(new RoleHierarchy(array_map(static function ($roles): array {
            return (array) $roles;
        }, $hierarchy)));
    }

    public function testEveryMemberHasThePermissionsOfAllMembers(): void
    {
        $this->assertSame(['period.view'], $this->resolver->resolve(['ROLE_USER']));
        $this->assertSame(['period.view'], $this->resolver->allMembers());
        $this->assertContains('period.view', $this->resolver->resolve(['ROLE_USER_VIEWER']), 'every role contains ROLE_USER');
        $this->assertSame([], $this->resolver->resolve([]));
    }

    public function testThePermissionsDuringTheShiftAreNotGivenByTheRoles(): void
    {
        $this->assertSame(['code.view'], $this->resolver->onShift());
        $this->assertNotContains('code.view', $this->resolver->resolve(['ROLE_USER_MANAGER']));
        $this->assertContains('code.view', $this->resolver->resolve(['ROLE_ADMIN']), 'at any time');
    }

    public function testAFormerRoleGivesItsPermissionsAndThoseOfTheRolesItContains(): void
    {
        $viewer = $this->resolver->resolve(['ROLE_USER_VIEWER']);
        $this->assertContains('member.view', $viewer);
        $this->assertContains('admin.access', $viewer, 'ROLE_USER_VIEWER contains ROLE_ADMIN_PANEL');
        $this->assertNotContains('member.list', $viewer);

        $manager = $this->resolver->resolve(['ROLE_USER_MANAGER']);
        $this->assertContains('member.list', $manager);
        $this->assertContains('member.view', $manager, 'ROLE_USER_MANAGER contains ROLE_USER_VIEWER');
        $this->assertNotContains('permission.view', $manager);

        $admin = $this->resolver->resolve(['ROLE_ADMIN']);
        foreach (['permission.view', 'member.list', 'shift.edit', 'helloasso.edit', 'event.edit'] as $code) {
            $this->assertContains($code, $admin);
        }
        $this->assertNotContains('commission.members.edit', $admin, 'kept for the super admin, as today');
    }

    public function testTheSuperAdminHasEveryPermission(): void
    {
        $this->assertSame(array_keys(PermissionCatalog::all()), $this->resolver->resolve(['ROLE_SUPER_ADMIN']));
    }

    public function testAWritePermissionGivesItsReadPermissionButNotItsParent(): void
    {
        $codes = $this->resolver->resolve(['member.timelog.edit']);

        $this->assertSame(['member.timelog.view', 'member.timelog.edit'], $codes, 'in the order of the catalog');
        $this->assertNotContains('member.view', $codes);
    }

    public function testCodesAndFormerRolesAddUp(): void
    {
        $codes = $this->resolver->resolve(['ROLE_FINANCE_MANAGER', 'mail.send', 'unknown', 'ROLE_UNKNOWN']);

        $this->assertSame(['admin.access', 'mail.send', 'period.view', 'helloasso.view', 'helloasso.edit', 'registration.view', 'registration.edit'], $codes);
        $this->assertTrue($this->resolver->grants(['ROLE_FINANCE_MANAGER'], 'registration.view'));
        $this->assertFalse($this->resolver->grants(['ROLE_FINANCE_MANAGER'], 'mail.send'));
    }

    public function testTheSourcesTellWhichFormerRoleGivesAPermission(): void
    {
        $sources = $this->resolver->sources(['ROLE_FINANCE_MANAGER', 'helloasso.edit']);

        $this->assertSame([], $sources['helloasso.edit'], 'given by its code');
        $this->assertSame([], $sources['helloasso.view'], 'included in a code');
        $this->assertSame(['ROLE_FINANCE_MANAGER'], $sources['registration.edit']);
        $this->assertSame(['ROLE_FINANCE_MANAGER'], $sources['admin.access']);
        $this->assertArrayNotHasKey('mail.send', $sources);
        $this->assertArrayNotHasKey('period.view', $sources, 'every member has it, not given by the formation');
    }
}
