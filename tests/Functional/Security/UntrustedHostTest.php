<?php

namespace App\Tests\Functional\Security;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A request whose Host is refused must get a 400 error page, rendered once.
 *
 * The error page used to embed controllers (render(controller(...)) in the
 * layout). Symfony renders each through a fresh sub-request, which rejected
 * the Host again: its error page embedded the same controller, and so on,
 * until the PHP worker ran out of memory (a 502, and a cheap denial of
 * service). Symfony refuses a malformed Host even without TRUSTED_HOSTS.
 *
 * Production mode (debug off): in debug mode Symfony shows its own exception
 * page, not the application's.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class UntrustedHostTest extends WebTestCase
{
    /** Beyond this many kernel.exception events, the recursion is cut short. */
    private const RECURSION_CAP = 5;

    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    /**
     * @dataProvider refusedHosts
     *
     * @param string[] $trustedHosts
     */
    public function testARefusedHostGetsA400ErrorPageRenderedOnce(string $host, array $trustedHosts): void
    {
        $client = static::createClient(['debug' => false]);
        Request::setTrustedHosts($trustedHosts);

        $exceptionEvents = 0;
        static::$container->get('event_dispatcher')->addListener(
            KernelEvents::EXCEPTION,
            static function (ExceptionEvent $event) use (&$exceptionEvents): void {
                // Without the fix the recursion is unbounded: cut it short, so
                // that a regression fails the assertions below instead of
                // exhausting the memory of the whole test run
                if (++$exceptionEvents > self::RECURSION_CAP) {
                    $event->setResponse(new Response('recursion', Response::HTTP_LOOP_DETECTED));
                }
            },
            PHP_INT_MAX
        );

        $client->request('GET', '/login', [], [], ['HTTP_HOST' => $host]);

        $this->assertSame(1, $exceptionEvents, 'The error page must not trigger further errors.');
        $this->assertSame(Response::HTTP_BAD_REQUEST, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('erreur 400', (string) $client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, string[]}>
     */
    public function refusedHosts(): iterable
    {
        yield 'host not matching TRUSTED_HOSTS' => ['evil.example', ['^localhost$']];

        yield 'malformed host, no TRUSTED_HOSTS' => ['x!y', []];
    }

    public function testATrustedHostStillGetsThePage(): void
    {
        $client = static::createClient(['debug' => false]);
        Request::setTrustedHosts(['^localhost$']);

        $client->request('GET', '/login');

        $this->assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }
}
