<?php

namespace App\Tests\Support;

use App\Entity\AccessToken;
use App\Entity\Client;
use App\Entity\User;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * For the functional tests of the JSON API (/api/v1): a user with a given
 * role, an OAuth access token of that user, and a GET request with the token
 * that returns the decoded body.
 *
 * Needs PersistsEntities (FunctionalTestCase uses it).
 */
trait ApiRequests
{
    /**
     * A member whose user has the given role.
     */
    protected function aUser(string $role): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles($role)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    /**
     * An access token of the user, written in the database: by default the one
     * of a tool that asked for every scope of the API.
     */
    protected function aTokenFor(User $user, string $scope = 'api_shifts_read api_shifts_write'): string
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

    /**
     * @param array<string, string> $query
     *
     * @return array<string, mixed> the decoded JSON body
     */
    protected function get(KernelBrowser $client, string $token, string $path, array $query = []): array
    {
        // As in production, where the entities come from the database and not from the test
        static::entityManager()->clear();

        $client->request('GET', $path, $query, [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $decoded = json_decode($client->getResponse()->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * A POST request with a JSON body and the token.
     *
     * @param array<string, mixed>|string $body an array (encoded as JSON) or a raw body
     *
     * @return array<string, mixed> the decoded JSON body of the answer
     */
    protected function post(KernelBrowser $client, string $token, string $path, $body): array
    {
        static::entityManager()->clear();

        $client->request('POST', $path, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'CONTENT_TYPE' => 'application/json'], is_string($body) ? $body : json_encode($body));

        $decoded = json_decode($client->getResponse()->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }
}
