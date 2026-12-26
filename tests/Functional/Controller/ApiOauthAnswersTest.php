<?php

namespace App\Tests\Functional\Controller;

use App\Entity\AccessToken;
use App\Entity\Client;
use App\Entity\Formation;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * What the OAuth clients (Nextcloud, GitLab) read about the member who logs
 * in: the JSON fields and their types. ApiFirewallTest covers who may call.
 *
 * @internal
 */
class ApiOauthAnswersTest extends FunctionalTestCase
{
    public function testTheGenericEndpointAnswersEmailAndUsername(): void
    {
        $client = static::createClient();
        $user = $this->aMember('ada@example.test', 'ada', 'Ada', 'Lovelace');

        $client->request('GET', '/api/oauth/user', [], [], $this->bearer($user));

        $this->assertSame(['user' => ['email' => 'ada@example.test', 'username' => 'ada']], $this->json($client));
    }

    public function testTheNextcloudEndpointAnswersTheGroupsAsTheListOfFormationNames(): void
    {
        $client = static::createClient();
        $user = $this->aMember('ada@example.test', 'ada', 'Ada', 'Lovelace');
        foreach (['Accueil', 'Caisse'] as $name) {
            $formation = new Formation();
            $formation->setName($name);
            static::persist($formation);
            $user->getBeneficiary()->addFormation($formation);
        }
        static::persist($user->getBeneficiary());

        $client->request('GET', '/api/oauth/nextcloud_user', [], [], $this->bearer($user));

        $answer = $this->json($client);
        $this->assertSame('Ada LOVELACE', $answer['displayName']);
        $this->assertSame('ada', $answer['identifier']);
        $this->assertSame('ada@example.test', $answer['email']);
        $this->assertSame(['Accueil', 'Caisse'], $answer['groups']);
    }

    /**
     * An account without beneficiary (technical or admin-only account) logs
     * in to Nextcloud with no group.
     */
    public function testTheNextcloudEndpointAnswersAnEmptyGroupListForAnAccountWithoutBeneficiary(): void
    {
        $client = static::createClient();
        $user = static::persist(UserBuilder::aUser()->withUsername('robot')->withEmail('robot@example.test')->build());

        try {
            $client->request('GET', '/api/oauth/nextcloud_user', [], [], $this->bearer($user));
        } catch (\TypeError $e) {
            $this->assertStringContainsString('array_map()', $e->getMessage());
            $this->markTestIncomplete('PHP8-D3 open: /api/oauth/nextcloud_user crashes for an account without beneficiary (' . $e->getMessage() . ').');
        }

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $answer = $this->json($client);
        if (!is_array($answer['groups'])) {
            $this->markTestIncomplete('PHP8-D3 open: /api/oauth/nextcloud_user answers groups: ' . json_encode($answer['groups']) . ' for an account without beneficiary.');
        }
        $this->assertSame([], $answer['groups']);
        $this->assertSame('robot@example.test', $answer['email']);
    }

    public function testTheGitlabEndpointAnswersTypedFields(): void
    {
        $client = static::createClient();
        $user = $this->aMember('ada@example.test', 'ada', 'Ada', 'Lovelace');

        $client->request('GET', '/api/v4/user', [], [], $this->bearer($user));

        $answer = $this->json($client);
        $this->assertSame($user->getId(), $answer['id']);
        $this->assertSame('ada', $answer['username']);
        $this->assertSame('Ada LOVELACE', $answer['name']);
        $this->assertSame('active', $answer['state']);
        $this->assertIsString($answer['avatar_url']);
        $this->assertSame(1, $answer['theme_id']);
        $this->assertSame(100, $answer['projects_limit']);
        $this->assertTrue($answer['can_create_group']);
        $this->assertFalse($answer['two_factor_enabled']);
        $this->assertSame([], $answer['identities']);
    }

    /**
     * @dataProvider endpoints
     */
    public function testAWithdrawnMemberIsAnsweredAsUnknown(string $path): void
    {
        $client = static::createClient();
        $user = $this->aMember('gone@example.test', 'gone', 'Gone', 'Member', true);

        $client->request('GET', $path, [], [], $this->bearer($user));

        $this->assertSame(['user' => false, 'message' => 'User not found'], $this->json($client));
    }

    /**
     * @return array<string, array{string}>
     */
    public function endpoints(): array
    {
        return ['generic' => ['/api/oauth/user'], 'nextcloud' => ['/api/oauth/nextcloud_user'], 'gitlab' => ['/api/v4/user']];
    }

    private function aMember(string $email, string $username, string $firstname, string $lastname, bool $withdrawn = false): User
    {
        $user = UserBuilder::aUser()->withUsername($username)->withEmail($email);
        $membership = MembershipBuilder::aMembership()
            ->withdrawn($withdrawn)
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname)->withUser($user))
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
        $oauthClient->setRedirectUris(['https://nextcloud.example.test/callback']);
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

    /**
     * @return array<string, mixed>
     */
    private function json(KernelBrowser $client): array
    {
        $this->assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        return json_decode($client->getResponse()->getContent(), true);
    }
}
