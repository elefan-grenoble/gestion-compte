<?php

namespace App\Tests\Functional\Security;

use App\Entity\Client;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The shifts API read with a token the application itself issues
 * (/oauth/v2/token), not one written in the database by the test: what a tool
 * of the cooperative does, from the request for a token to the reading.
 *
 * @internal
 */
class ApiShiftOauthFlowTest extends FunctionalTestCase
{
    private const DAY = '2031-03-10';

    public function testAShiftManagerReadsTheShiftsWithATokenOfThePasswordGrant(): void
    {
        $client = static::createClient();
        $oauthClient = $this->anOauthClient('password');
        $manager = $this->aUser('ROLE_SHIFT_MANAGER');
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime(self::DAY . ' 09:00'))->build();
        static::persist($shift->getJob(), $shift);

        $token = $this->tokenOf($client, [
            'grant_type' => 'password',
            'client_id' => $oauthClient->getPublicId(),
            'client_secret' => $oauthClient->getSecret(),
            'username' => $manager->getUsername(),
            'password' => 'password',
            'scope' => 'api_shifts_read',
        ]);
        $client->request('GET', '/api/v1/shifts', ['from' => self::DAY, 'to' => self::DAY], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertSame([$shift->getId()], array_column(json_decode($client->getResponse()->getContent(), true)['items'], 'id'));
    }

    /**
     * The token carries the rights of its user: a member who does not manage
     * the shifts gets a token, and the API refuses it.
     */
    public function testATokenOfAMemberWhoDoesNotManageTheShiftsIsRefused(): void
    {
        $client = static::createClient();
        $oauthClient = $this->anOauthClient('password');
        $member = $this->aUser('ROLE_USER');

        $token = $this->tokenOf($client, [
            'grant_type' => 'password',
            'client_id' => $oauthClient->getPublicId(),
            'client_secret' => $oauthClient->getSecret(),
            'username' => $member->getUsername(),
            'password' => 'password',
            'scope' => 'api_shifts_read',
        ]);
        $client->request('GET', '/api/v1/shifts', ['from' => self::DAY, 'to' => self::DAY], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * The scope a tool asks for a login (oauth_login) does not open the API,
     * even for a shift manager: the tool must ask for the scope of the shifts.
     */
    public function testATokenAskedForALoginOnlyCannotReadTheShifts(): void
    {
        $client = static::createClient();
        $oauthClient = $this->anOauthClient('password');
        $manager = $this->aUser('ROLE_SHIFT_MANAGER');

        $token = $this->tokenOf($client, [
            'grant_type' => 'password',
            'client_id' => $oauthClient->getPublicId(),
            'client_secret' => $oauthClient->getSecret(),
            'username' => $manager->getUsername(),
            'password' => 'password',
            'scope' => 'oauth_login',
        ]);
        $client->request('GET', '/api/v1/shifts', ['from' => self::DAY, 'to' => self::DAY], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    public function testAnUnknownScopeGetsNoToken(): void
    {
        $client = static::createClient();
        $oauthClient = $this->anOauthClient('password');
        $manager = $this->aUser('ROLE_SHIFT_MANAGER');

        $client->request('POST', '/oauth/v2/token', [
            'grant_type' => 'password',
            'client_id' => $oauthClient->getPublicId(),
            'client_secret' => $oauthClient->getSecret(),
            'username' => $manager->getUsername(),
            'password' => 'password',
            'scope' => 'api_everything',
        ]);

        $this->assertSame(400, $client->getResponse()->getStatusCode());
        $this->assertSame('invalid_scope', json_decode($client->getResponse()->getContent(), true)['error']);
    }

    public function testAWrongPasswordGetsNoToken(): void
    {
        $client = static::createClient();
        $oauthClient = $this->anOauthClient('password');
        $manager = $this->aUser('ROLE_SHIFT_MANAGER');

        $client->request('POST', '/oauth/v2/token', [
            'grant_type' => 'password',
            'client_id' => $oauthClient->getPublicId(),
            'client_secret' => $oauthClient->getSecret(),
            'username' => $manager->getUsername(),
            'password' => 'not-the-password',
        ]);

        $this->assertSame(400, $client->getResponse()->getStatusCode());
        $this->assertArrayNotHasKey('access_token', json_decode($client->getResponse()->getContent(), true));
    }

    /**
     * A client_credentials token belongs to no user, so it has none of the
     * roles of a shift manager: a tool must act as a user (password grant).
     */
    public function testATokenWithoutUserCannotReadTheShifts(): void
    {
        $client = static::createClient();
        $oauthClient = $this->anOauthClient('client_credentials');

        $token = $this->tokenOf($client, [
            'grant_type' => 'client_credentials',
            'client_id' => $oauthClient->getPublicId(),
            'client_secret' => $oauthClient->getSecret(),
        ]);
        $client->request('GET', '/api/v1/shifts', ['from' => self::DAY, 'to' => self::DAY], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    private function anOauthClient(string $grantType): Client
    {
        $oauthClient = new Client();
        $oauthClient->setRedirectUris(['https://tool.example.test/callback']);
        $oauthClient->setAllowedGrantTypes([$grantType]);
        $oauthClient->setAllowedScopes(['oauth_login', 'api_shifts_read']);
        static::persist($oauthClient);

        return $oauthClient;
    }

    private function aUser(string $role): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles($role)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    /**
     * @param array<string, string> $parameters
     */
    private function tokenOf(KernelBrowser $client, array $parameters): string
    {
        $client->request('POST', '/oauth/v2/token', $parameters);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('access_token', $body);

        return $body['access_token'];
    }
}
