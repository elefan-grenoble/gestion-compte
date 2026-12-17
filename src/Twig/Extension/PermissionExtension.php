<?php

namespace App\Twig\Extension;

use App\Security\Permission\Permission;
use App\Security\Permission\PermissionCatalog;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The permission of a code in the templates, null for a legacy role.
 */
class PermissionExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('permission', [$this, 'permission']),
        ];
    }

    public function permission(string $code): ?Permission
    {
        return PermissionCatalog::has($code) ? PermissionCatalog::get($code) : null;
    }
}
