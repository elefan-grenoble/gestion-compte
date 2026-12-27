<?php

namespace App\Security;

use App\Entity\Membership;
use App\Entity\User;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The `?token=` parameter that lets a user who opened a membership through
 * /member/edit (ROLE_USER_VIEWER) edit it, see MembershipVoter::canEdit().
 *
 * A token is bound to a membership, a user, a day and a key held in the
 * session, which only open() writes. It is signed with the application
 * secret: knowing every term but the secret is not enough to compute one.
 * Without a session key there is no token at all, and none is accepted: the
 * token used to be an md5 of values an ordinary member knows as soon as the
 * key was missing, which it always was for them.
 */
class MembershipEditToken
{
    private const SESSION_KEY = 'token_key';

    /** @var RequestStack */
    private $requestStack;

    /** @var string */
    private $secret;

    public function __construct(RequestStack $requestStack, string $secret)
    {
        $this->requestStack = $requestStack;
        $this->secret = $secret;
    }

    /**
     * Gives the current session a new key: from now on it gets tokens, and
     * those issued before are void. To call only once the user has proved
     * the right to open a membership.
     */
    public function open(): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession()) {
            return;
        }

        $request->getSession()->set(self::SESSION_KEY, bin2hex(random_bytes(16)));
    }

    /**
     * The token of the membership for this user, or null when the session
     * holds no key (a null route parameter is left out of the URL).
     */
    public function generate(Membership $membership, User $user): ?string
    {
        $sessionKey = $this->sessionKey();
        if (null === $sessionKey || '' === $this->secret) {
            return null;
        }

        $payload = implode('|', [$membership->getId(), $user->getUsername(), $sessionKey, date('Y-m-d')]);

        return hash_hmac('sha256', $payload, $this->secret);
    }

    /**
     * @param mixed $token the value received in the request
     */
    public function isValid(Membership $membership, User $user, $token): bool
    {
        if (!is_string($token) || '' === $token) {
            return false;
        }

        $expected = $this->generate($membership, $user);

        return null !== $expected && hash_equals($expected, $token);
    }

    private function sessionKey(): ?string
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession()) {
            return null;
        }

        $key = $request->getSession()->get(self::SESSION_KEY);

        return is_string($key) && '' !== $key ? $key : null;
    }
}
