<?php

namespace App\Twig\Extension;

use App\Entity\Formation;
use App\Security\Permission\Permission;
use App\Security\Permission\PermissionCatalog;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * To go from the members to their formations and from the formations to their permissions.
 */
class PermissionExtension extends AbstractExtension
{
    /** @var AuthorizationCheckerInterface */
    private $authorizationChecker;

    /** @var UrlGeneratorInterface */
    private $urlGenerator;

    public function __construct(AuthorizationCheckerInterface $authorizationChecker, UrlGeneratorInterface $urlGenerator)
    {
        $this->authorizationChecker = $authorizationChecker;
        $this->urlGenerator = $urlGenerator;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('permission', [$this, 'permission']),
            new TwigFunction('formation_path', [$this, 'formationPath']),
        ];
    }

    /**
     * The permission of a code, null for a former role (ROLE_…).
     */
    public function permission(string $code): ?Permission
    {
        return PermissionCatalog::has($code) ? PermissionCatalog::get($code) : null;
    }

    /**
     * Where to see a formation and its permissions: its page if one can edit it,
     * else its line in the list of the formations, null if one cannot see them.
     */
    public function formationPath(Formation $formation): ?string
    {
        if ($this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            return $this->urlGenerator->generate('formation_edit', ['id' => $formation->getId()]);
        }
        if ($this->authorizationChecker->isGranted('formation.view')) {
            return $this->urlGenerator->generate('formation_list') . '#formation_' . $formation->getId();
        }

        return null;
    }
}
