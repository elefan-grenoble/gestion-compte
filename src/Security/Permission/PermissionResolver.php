<?php

namespace App\Security\Permission;

use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Which permissions a list of roles gives: permission codes, and former roles
 * (ROLE_ADMIN…) read through PermissionCatalog::LEGACY_ROLES.
 */
class PermissionResolver
{
    public const SUPER_ADMIN = 'ROLE_SUPER_ADMIN';

    /** Every member has it, so every member has the permissions of PermissionCatalog::ALL_MEMBERS. */
    public const MEMBER = 'ROLE_USER';

    private RoleHierarchyInterface $roleHierarchy;

    public function __construct(RoleHierarchyInterface $roleHierarchy)
    {
        $this->roleHierarchy = $roleHierarchy;
    }

    /**
     * @param string[] $roles the roles of an account (its own and those of its formations), or of a formation
     *
     * @return string[] the permission codes, in the order of the catalog
     */
    public function resolve(array $roles): array
    {
        $reachable = $this->roleHierarchy->getReachableRoleNames(array_values(array_map('strval', $roles)));
        if (in_array(self::SUPER_ADMIN, $reachable, true)) {
            return array_keys(PermissionCatalog::all());
        }

        $codes = in_array(self::MEMBER, $reachable, true) ? PermissionCatalog::ALL_MEMBERS : [];
        foreach ($reachable as $role) {
            if (isset(PermissionCatalog::LEGACY_ROLES[$role])) {
                $codes = array_merge($codes, PermissionCatalog::LEGACY_ROLES[$role]);
            } elseif (PermissionCatalog::has($role)) {
                $codes[] = $role;
            }
        }

        return $this->withViews($codes);
    }

    /**
     * @param string[] $roles
     */
    public function grants(array $roles, string $code): bool
    {
        return in_array($code, $this->resolve($roles), true);
    }

    /**
     * The permissions of the pseudo-formation "Tous les membres".
     *
     * @return string[]
     */
    public function allMembers(): array
    {
        return $this->withViews(PermissionCatalog::ALL_MEMBERS);
    }

    /**
     * The permissions of the pseudo-formation "En créneau", given only during the shift (by PermissionVoter).
     *
     * @return string[]
     */
    public function onShift(): array
    {
        return $this->withViews(PermissionCatalog::ON_SHIFT);
    }

    /**
     * Where each permission comes from, for the roles of a formation. The permissions
     * every member has are left out: a formation does not give them.
     *
     * @param string[] $roles
     *
     * @return array<string, string[]> permission code => the former roles that give it ([] when the code itself is given)
     */
    public function sources(array $roles): array
    {
        $roles = array_map('strval', $roles);
        $codes = array_filter($roles, [PermissionCatalog::class, 'has']);

        // given by permission codes: no former role to tell
        $sources = array_fill_keys($this->resolve($codes), []);
        foreach (array_diff($roles, $codes) as $role) {
            foreach ($this->resolve([$role]) as $code) {
                if (!isset($sources[$code]) || [] !== $sources[$code]) {
                    $sources[$code][] = $role;
                }
            }
        }

        return array_diff_key($sources, array_flip($this->allMembers()));
    }

    /**
     * Adds the read permission of each write permission, and sorts in the order of the catalog.
     *
     * @param string[] $codes
     *
     * @return string[]
     */
    private function withViews(array $codes): array
    {
        $granted = [];
        while ($codes) {
            $code = array_pop($codes);
            if (isset($granted[$code]) || !PermissionCatalog::has($code)) {
                continue;
            }
            $granted[$code] = true;
            if (null !== $view = PermissionCatalog::get($code)->getView()) {
                $codes[] = $view;
            }
        }

        return array_values(array_filter(array_keys(PermissionCatalog::all()), static function (string $code) use ($granted): bool {
            return isset($granted[$code]);
        }));
    }
}
