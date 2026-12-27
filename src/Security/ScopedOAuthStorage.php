<?php

namespace App\Security;

use App\Entity\Client;
use FOS\OAuthServerBundle\Storage\OAuthStorage;
use OAuth2\Model\IOAuth2Client;
use OAuth2\OAuth2;
use OAuth2\OAuth2ServerException;
use Symfony\Component\HttpFoundation\Response;
use FOS\OAuthServerBundle\Model\AccessTokenInterface;
use FOS\OAuthServerBundle\Model\AuthCodeInterface;
use FOS\OAuthServerBundle\Model\RefreshTokenInterface;

/**
 * The storage of the OAuth2 server, which also keeps every client within its
 * own scopes (Client::getAllowedScopes()).
 *
 * The server only knows one list of scopes, the same for every client, and
 * the consent a member gives is to a client, not to a scope: without this, a
 * service a member once allowed to log them in could ask for the scope of an
 * API and get it with no question asked.
 *
 * Every authorization code, access token and refresh token is written here,
 * whatever the grant: none can be issued with a scope its client does not have.
 */
class ScopedOAuthStorage extends OAuthStorage
{
    /**
     * The scopes the server checks the request against, and gives when the
     * request names none: the client's, instead of all the scopes of the server.
     *
     * @param mixed $username
     * @param mixed $password
     *
     * @return array<string, mixed>|false
     */
    public function checkUserCredentials(IOAuth2Client $client, $username, $password)
    {
        $stored = parent::checkUserCredentials($client, $username, $password);

        return is_array($stored) ? $stored + ['scope' => $this->scopesOf($client)] : $stored;
    }

    /**
     * @param mixed $client_secret
     *
     * @return array<string, string>|false
     */
    public function checkClientCredentialsGrant(IOAuth2Client $client, $client_secret)
    {
        if (!parent::checkClientCredentialsGrant($client, $client_secret)) {
            return false;
        }

        return ['scope' => $this->scopesOf($client)];
    }

    /**
     * @param mixed      $code
     * @param mixed      $data
     * @param mixed      $redirect_uri
     * @param mixed      $expires
     * @param null|mixed $scope
     *
     * @return AuthCodeInterface
     */
    public function createAuthCode($code, IOAuth2Client $client, $data, $redirect_uri, $expires, $scope = null)
    {
        $this->refuseAScopeTheClientDoesNotHave($client, $scope);

        return parent::createAuthCode($code, $client, $data, $redirect_uri, $expires, $scope);
    }

    /**
     * @param mixed      $tokenString
     * @param mixed      $data
     * @param mixed      $expires
     * @param null|mixed $scope
     *
     * @return AccessTokenInterface
     */
    public function createAccessToken($tokenString, IOAuth2Client $client, $data, $expires, $scope = null)
    {
        $this->refuseAScopeTheClientDoesNotHave($client, $scope);

        return parent::createAccessToken($tokenString, $client, $data, $expires, $scope);
    }

    /**
     * @param mixed      $tokenString
     * @param mixed      $data
     * @param mixed      $expires
     * @param null|mixed $scope
     *
     * @return RefreshTokenInterface
     */
    public function createRefreshToken($tokenString, IOAuth2Client $client, $data, $expires, $scope = null)
    {
        $this->refuseAScopeTheClientDoesNotHave($client, $scope);

        return parent::createRefreshToken($tokenString, $client, $data, $expires, $scope);
    }

    private function scopesOf(IOAuth2Client $client): string
    {
        return $client instanceof Client ? implode(' ', $client->getAllowedScopes()) : Client::DEFAULT_SCOPE;
    }

    /**
     * @param mixed $scope
     *
     * @throws OAuth2ServerException
     */
    private function refuseAScopeTheClientDoesNotHave(IOAuth2Client $client, $scope): void
    {
        $requested = null === $scope ? null : (string) $scope;
        $allowed = $client instanceof Client
            ? $client->allowsScope($requested)
            : in_array(trim((string) $requested), ['', Client::DEFAULT_SCOPE], true);

        if (!$allowed) {
            throw new OAuth2ServerException((string) Response::HTTP_BAD_REQUEST, OAuth2::ERROR_INVALID_SCOPE, 'This client is not allowed to ask for this scope.');
        }
    }
}
