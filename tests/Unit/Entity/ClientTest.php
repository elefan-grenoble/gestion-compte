<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Client;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class ClientTest extends TestCase
{
    public function testAClientHasTheLoginScopeUntilItIsGivenAList(): void
    {
        $client = new Client();

        $this->assertSame(['oauth_login'], $client->getAllowedScopes());
        $this->assertTrue($client->allowsScope('oauth_login'));
        $this->assertFalse($client->allowsScope('api_shifts_read'));
    }

    public function testAListReplacesTheLoginScope(): void
    {
        $client = (new Client())->setAllowedScopes(['api_shifts_read', 'api_shifts_write', 'api_shifts_read', '']);

        $this->assertSame(['api_shifts_read', 'api_shifts_write'], $client->getAllowedScopes());
        $this->assertTrue($client->allowsScope('api_shifts_write api_shifts_read'));
        $this->assertFalse($client->allowsScope('oauth_login'));
    }

    public function testAnEmptyListGivesTheLoginScopeBack(): void
    {
        $client = (new Client())->setAllowedScopes(['api_shifts_read'])->setAllowedScopes([]);

        $this->assertSame(['oauth_login'], $client->getAllowedScopes());
    }

    /**
     * One scope outside the list is enough to refuse the whole request.
     */
    public function testEveryRequestedScopeMustBeAllowed(): void
    {
        $client = (new Client())->setAllowedScopes(['oauth_login', 'api_shifts_read']);

        $this->assertTrue($client->allowsScope("oauth_login  api_shifts_read\n"));
        $this->assertFalse($client->allowsScope('oauth_login api_shifts_write'));
        $this->assertFalse($client->allowsScope('api_shifts_read_all'));
    }

    /**
     * A token without scope opens nothing: asking for none is never refused.
     */
    public function testARequestForNoScopeIsAllowed(): void
    {
        $client = new Client();

        $this->assertTrue($client->allowsScope(null));
        $this->assertTrue($client->allowsScope(' '));
    }
}
