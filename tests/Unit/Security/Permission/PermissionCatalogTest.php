<?php

namespace App\Tests\Unit\Security\Permission;

use App\Security\Permission\PermissionCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * @internal
 */
class PermissionCatalogTest extends TestCase
{
    public function testEachPermissionIsComplete(): void
    {
        foreach (PermissionCatalog::all() as $code => $permission) {
            $this->assertSame($code, $permission->getCode());
            $this->assertMatchesRegularExpression('/^[a-z_]+(\.[a-z_]+)+$/', $code, 'a code is never a role: ROLE_ is kept for the former roles');
            $this->assertArrayHasKey($permission->getCategory(), PermissionCatalog::CATEGORIES, $code);
            $this->assertNotSame('', trim($permission->getLabel()), $code);
            $this->assertNotSame('', trim($permission->getDescription()), $code);
        }
    }

    public function testParentsAndViewsArePermissionsOfTheSameCategory(): void
    {
        foreach (PermissionCatalog::all() as $code => $permission) {
            foreach ([$permission->getParent(), $permission->getView()] as $other) {
                if (null === $other) {
                    continue;
                }
                $this->assertTrue(PermissionCatalog::has($other), $code . ' refers to ' . $other);
                $this->assertNotSame($code, $other);
                $this->assertSame($permission->getCategory(), PermissionCatalog::get($other)->getCategory(), $code);
            }
        }
    }

    public function testAPermissionComesAfterItsParent(): void
    {
        $order = array_flip(array_keys(PermissionCatalog::all()));
        foreach (PermissionCatalog::all() as $code => $permission) {
            if (null !== $permission->getParent()) {
                $this->assertGreaterThan($order[$permission->getParent()], $order[$code], $code . ' is shown under its parent');
            }
        }
    }

    public function testTheFormerRolesAreThoseOfTheHierarchyAndGivePermissionsOfTheCatalog(): void
    {
        $hierarchy = Yaml::parseFile(dirname(__DIR__, 4) . '/config/packages/security.yaml')['security']['role_hierarchy'];

        foreach (PermissionCatalog::LEGACY_ROLES as $role => $codes) {
            $this->assertArrayHasKey($role, $hierarchy, $role);
            $this->assertNotEmpty($codes, $role);
            foreach ($codes as $code) {
                $this->assertTrue(PermissionCatalog::has($code), $role . ' gives ' . $code);
            }
        }
    }

    public function testThePseudoFormationsGivePermissionsOfTheCatalog(): void
    {
        foreach (PermissionCatalog::PSEUDO_FORMATIONS as $pseudoFormation => $definition) {
            $this->assertNotEmpty($definition['label'], $pseudoFormation);
            foreach ($definition['permissions'] as $code) {
                $this->assertTrue(PermissionCatalog::has($code), $pseudoFormation . ' gives ' . $code);
            }
        }
    }

    public function testByCategoryKeepsEveryPermissionOnce(): void
    {
        $codes = [];
        foreach (PermissionCatalog::byCategory() as $label => $permissions) {
            $this->assertContains($label, PermissionCatalog::CATEGORIES);
            $this->assertNotEmpty($permissions, $label);
            $codes = array_merge($codes, array_keys($permissions));
        }

        $this->assertSame(array_keys(PermissionCatalog::all()), $codes);
    }

    public function testAnUnknownPermissionIsRefused(): void
    {
        $this->assertFalse(PermissionCatalog::has('ROLE_ADMIN'));
        $this->expectException(\InvalidArgumentException::class);
        PermissionCatalog::get('nope.nope');
    }
}
