<?php

namespace App\Security;

use App\Entity\Client;
use OAuth2\OAuth2;
use OAuth2\OAuth2RedirectException;
use Symfony\Component\HttpFoundation\Request;

/**
 * The OAuth2 server, which tells a client through its redirection URI that it
 * asked the authorization page for a scope it does not have.
 *
 * ScopedOAuthStorage already refuses to write such a code or token, but from
 * there the refusal can only be a 400 shown to the member: the client would
 * never hear of it. RFC 6749 (4.1.2.1 and 4.2.2.1) wants the error sent to
 * the redirection URI, once that URI is known to be one of the client's.
 */
class ScopedOAuth2 extends OAuth2
{
    public function finishClientAuthorization($isAuthorized, $data = null, ?Request $request = null, $scope = null)
    {
        // Throws, without redirecting, when the client or its redirection URI
        // is not valid: what follows only redirects to a checked URI.
        $params = $this->getAuthorizeParams($request);

        $client = $params['client'];
        if ($isAuthorized && $client instanceof Client && !$client->allowsScope(null === $scope ? null : (string) $scope)) {
            throw new OAuth2RedirectException($params['redirect_uri'], self::ERROR_INVALID_SCOPE, 'This client is not allowed to ask for this scope.', $params['state'] ?? null, self::RESPONSE_TYPE_ACCESS_TOKEN === $params['response_type'] ? self::TRANSPORT_FRAGMENT : self::TRANSPORT_QUERY);
        }

        return parent::finishClientAuthorization($isAuthorized, $data, $request, $scope);
    }
}
