<?php

namespace App\Tests\Functional\Controller;

use App\Entity\AccessToken;
use App\Entity\Client;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * GET /api/oauth/userinfo: the identity of the member who logs in a tool,
 * with a stable identifier and the roles of the account.
 *
 * @internal
 */
class ApiOauthUserinfoTest extends FunctionalTestCase
{
    public function testTheIdentityCarriesAStableIdAndTheRolesOfTheAccount(): void
    {
        $client = static::createClient();
        $user = $this->aMember('ada', 'ROLE_ADMIN');

        $client->request('GET', '/api/oauth/userinfo', [], [], $this->bearer($user));

        $this->assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame(['sub', 'email', 'preferred_username', 'name', 'roles'], array_keys($body));
        $this->assertSame((string) $user->getId(), $body['sub']);
        $this->assertSame('ada@example.test', $body['email']);
        $this->assertSame('ada', $body['preferred_username']);
        $this->assertSame('Ada LOVELACE', $body['name']);
        $this->assertContains('ROLE_ADMIN', $body['roles']);
        $this->assertNotContains('ROLE_OAUTH_LOGIN', $body['roles'], 'What the token opens is not a role of the account');
    }

    public function testAMemberWithoutRoleHasNoBoardRole(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/oauth/userinfo', [], [], $this->bearer($this->aMember('bob', 'ROLE_USER')));

        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame([], array_values(array_diff($body['roles'], ['ROLE_USER'])));
    }

    public function testAWithdrawnMemberIsRefused(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/oauth/userinfo', [], [], $this->bearer($this->aMember('gone', 'ROLE_ADMIN', true)));

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame('access_denied', $body['error']);
        $this->assertArrayNotHasKey('sub', $body);
    }

    public function testWithoutTokenTheIdentityIsRefused(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/oauth/userinfo');

        $this->assertSame(401, $client->getResponse()->getStatusCode());
    }

    private function aMember(string $username, string $role, bool $withdrawn = false): User
    {
        $membership = MembershipBuilder::aMembership()
            ->withdrawn($withdrawn)
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Ada', 'Lovelace')->withUser(
                UserBuilder::aUser()->withUsername($username)->withEmail($username . '@example.test')->withRoles($role)
            ))
            ->build()
        ;

        return static::persist($membership)->getMainBeneficiary()->getUser();
    }

    /**
     * @return array<string, string>
     */
    private function bearer(User $user): array
    {
        $oauthClient = new Client();
        $oauthClient->setRedirectUris(['https://tool.example.test/callback']);
        $oauthClient->setAllowedGrantTypes(['authorization_code']);
        static::persist($oauthClient);

        $token = new AccessToken();
        $token->setClient($oauthClient);
        $token->setUser($user);
        $token->setToken(bin2hex(random_bytes(16)));
        $token->setExpiresAt(time() + 3600);
        $token->setScope('oauth_login');
        static::persist($token);

        return ['HTTP_AUTHORIZATION' => 'Bearer ' . $token->getToken()];
    }
}
