<?php

namespace App\Tests\Functional\Security;

use App\Entity\AccessToken;
use App\Entity\Client;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The role of the user is not enough to use the JSON API (/api/v1): the token
 * must carry the scope of the route. The members' area is also the OAuth
 * server of other tools (wiki, chat...), which get a token of scope
 * oauth_login each time a member logs in: such a token opens nothing here,
 * whatever the roles of the member.
 *
 * @internal
 */
class ApiScopeTest extends FunctionalTestCase
{
    /**
     * @dataProvider routes
     */
    public function testATokenWithTheScopeOfTheRouteIsLetIn(string $method, string $path, string $role, string $scope): void
    {
        $client = static::createClient();

        $client->request($method, $path, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->aTokenFor($this->aUser($role), $scope)]);

        // let in: whatever the controller then answers (missing parameter, unknown id...)
        $this->assertNotContains($client->getResponse()->getStatusCode(), [401, 403], (string) $client->getResponse()->getContent());
    }

    /**
     * @dataProvider routes
     */
    public function testATokenOfAToolTheMemberLoggedInIsRefused(string $method, string $path, string $role): void
    {
        $this->assertRefused($method, $path, $role, 'oauth_login');
    }

    /**
     * @dataProvider routes
     */
    public function testATokenWithoutScopeIsRefused(string $method, string $path, string $role): void
    {
        $this->assertRefused($method, $path, $role, null);
    }

    /**
     * @dataProvider routes
     */
    public function testTheScopeOfAnotherRouteIsNotEnough(string $method, string $path, string $role, string $scope): void
    {
        $others = array_diff(array_unique(array_column($this->routes(), 3)), [$scope]);

        // every other scope of the API at once, and one the API does not know
        $this->assertRefused($method, $path, $role, implode(' ', array_merge($others, ['api_nothing_read'])));
    }

    /**
     * Every route of the API: method, path, a role that is allowed to use it, the scope it asks for.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public function routes(): array
    {
        return [
            'GET /api/v1/shifts' => ['GET', '/api/v1/shifts', 'ROLE_SHIFT_MANAGER', 'api_shifts_read'],
            'GET /api/v1/shifts/1' => ['GET', '/api/v1/shifts/1', 'ROLE_SHIFT_MANAGER', 'api_shifts_read'],
            'POST /api/v1/shifts/1/validate' => ['POST', '/api/v1/shifts/1/validate', 'ROLE_SHIFT_MANAGER', 'api_shifts_write'],
        ];
    }

    private function assertRefused(string $method, string $path, string $role, ?string $scope): void
    {
        $client = static::createClient();

        $client->request($method, $path, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->aTokenFor($this->aUser($role), $scope)]);

        $this->assertSame(403, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertSame('forbidden', json_decode($client->getResponse()->getContent(), true)['error']['code']);
    }

    /**
     * A member whose user has the given role.
     */
    private function aUser(string $role): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles($role)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    /**
     * An access token of the user with the given scope, written in the database.
     */
    private function aTokenFor(User $user, ?string $scope): string
    {
        $client = new Client();
        $client->setRedirectUris(['https://tool.example.test/callback']);
        $client->setAllowedGrantTypes(['authorization_code']);
        static::persist($client);

        $token = new AccessToken();
        $token->setClient($client);
        $token->setUser($user);
        $token->setToken(bin2hex(random_bytes(16)));
        $token->setExpiresAt(time() + 3600);
        $token->setScope($scope);
        static::persist($token);

        return $token->getToken();
    }
}
