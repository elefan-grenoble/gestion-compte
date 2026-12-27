<?php

// src/App/Entity/Client.php

namespace App\Entity;

use FOS\OAuthServerBundle\Entity\Client as BaseClient;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\Collection;

/**
 * @ORM\Entity
 */
class Client extends BaseClient
{
    /**
     * The scope of the services that only log a member in: every client has
     * it until it is given a list of its own.
     */
    public const DEFAULT_SCOPE = 'oauth_login';

    /**
     * @ORM\Id
     *
     * @ORM\Column(type="integer")
     *
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    protected $id;

    /**
     * @ORM\ManyToOne(targetEntity="Service", inversedBy="clients")
     *
     * @ORM\JoinColumn(name="service_id", referencedColumnName="id")
     */
    private $service;

    /**
     * Many Clients have Many Users.
     *
     * @ORM\ManyToMany(targetEntity="User", mappedBy="clients")
     */
    private $users;

    /**
     * The scopes a token of this client may carry. Null: the login scope only.
     *
     * @var null|string[]
     *
     * @ORM\Column(name="allowed_scopes", type="simple_array", nullable=true)
     */
    private $allowedScopes;

    public function __construct()
    {
        parent::__construct();
        // your own logic
    }

    /**
     * @return string
     */
    public function getUrls()
    {
        return implode(',', $this->getRedirectUris());

    }

    /**
     * Set service.
     *
     * @return Client
     */
    public function setService(?Service $service = null)
    {
        $this->service = $service;

        return $this;
    }

    /**
     * Get service.
     *
     * @return Service
     */
    public function getService()
    {
        return $this->service;
    }

    /**
     * Add user.
     *
     * @return Client
     */
    public function addUser(User $user)
    {
        $this->users[] = $user;

        return $this;
    }

    /**
     * Remove user.
     */
    public function removeUser(User $user)
    {
        $this->users->removeElement($user);
    }

    /**
     * Get users.
     *
     * @return Collection
     */
    public function getUsers()
    {
        return $this->users;
    }

    /**
     * The scopes a token of this client may carry.
     *
     * @return string[]
     */
    public function getAllowedScopes(): array
    {
        return $this->allowedScopes ?: [self::DEFAULT_SCOPE];
    }

    /**
     * @param string[] $scopes an empty list gives the login scope back
     */
    public function setAllowedScopes(array $scopes): self
    {
        $this->allowedScopes = array_values(array_unique(array_filter($scopes))) ?: null;

        return $this;
    }

    /**
     * Whether every scope of a request (separated by spaces) is one of the
     * client's. A request for no scope is always allowed: its token opens nothing.
     */
    public function allowsScope(?string $scope): bool
    {
        $requested = preg_split('/\s+/', trim((string) $scope), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [] === array_diff($requested, $this->getAllowedScopes());
    }
}
