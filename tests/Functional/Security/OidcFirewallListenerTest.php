<?php

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * With OIDC_ENABLE=true the identity provider owns the accounts: the login
 * form is replaced by the provider and the tools that edit accounts, roles or
 * memberships are closed, whoever the user is (OidcFirewallListener).
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class OidcFirewallListenerTest extends FunctionalTestCase
{
    use ShiftScenarios;

    public function testTheLoginPageSendsToTheIdentityProvider(): void
    {
        $client = static::withEnv(['OIDC_ENABLE' => 'true'], function () {
            $client = static::createClient();
            $client->request('GET', '/login');

            return $client;
        });

        $this->assertTrue($client->getResponse()->isRedirect('/oauth/login'));
    }

    public function testWithoutOidcTheLoginPageIsTheForm(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/login');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame(1, $crawler->filterXPath('//input[@name="_password"]')->count());
    }

    /**
     * @dataProvider toolsClosedByOidc
     */
    public function testTheToolsOfTheAccountsAreClosedEvenToASuperAdmin(string $method, string $uri): void
    {
        $closed = static::withEnv(['OIDC_ENABLE' => 'true'], function () use ($method, $uri) {
            return $this->statusOf(static::createAuthenticatedClient($this->aSuperAdmin()), $method, $uri);
        });
        $this->assertSame(403, $closed);

        $this->assertNotSame(403, $this->statusOf(static::createAuthenticatedClient($this->aSuperAdmin()), $method, $uri), 'The tool must stay open when OIDC is off.');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function toolsClosedByOidc(): array
    {
        return [
            'user import' => ['GET', '/admin/importcsv'],
            'new member' => ['GET', '/member/new'],
            'registrations' => ['GET', '/registrations/'],
            'role removal' => ['POST', '/user/1/removeRole/ROLE_ADMIN'],
        ];
    }

    /**
     * The status the user gets (the refusal of the listener reaches the test
     * client as an exception).
     */
    private function statusOf(KernelBrowser $client, string $method, string $uri): int
    {
        try {
            $client->request($method, $uri);
        } catch (AccessDeniedException|AccessDeniedHttpException $e) {
            return 403;
        }

        return $client->getResponse()->getStatusCode();
    }

    public function testThePagesThatDoNotEditAccountsStayOpen(): void
    {
        $status = static::withEnv(['OIDC_ENABLE' => 'true'], function () {
            $client = static::createAuthenticatedClient($this->aSuperAdmin());
            $client->request('GET', '/admin/');

            return $client->getResponse()->getStatusCode();
        });

        $this->assertSame(200, $status);
    }

    private function aSuperAdmin(): User
    {
        return static::persist(
            MembershipBuilder::aMembership()->withMainBeneficiary(
                BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles('ROLE_SUPER_ADMIN'))
            )->build()
        )->getMainBeneficiary()->getUser();
    }
}
