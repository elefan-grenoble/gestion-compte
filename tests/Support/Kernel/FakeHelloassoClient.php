<?php

namespace App\Tests\Support\Kernel;

use App\Providers\Helloasso\HelloassoClient;

/**
 * Stands in for the HelloAsso API client in a kernel built by
 * FakeRemoteServicesKernel: every call is answered by the handler a test
 * registered with on(), nothing reaches the network. The constructor is the
 * parent's, so the container wires it as it wires the real client.
 *
 * State is static because each request of the test client boots its own
 * container.
 *
 * @internal
 */
class FakeHelloassoClient extends HelloassoClient
{
    /** @var array<string, callable> */
    private static $handlers = [];

    /** @var array<int, array{string, array}> */
    private static $calls = [];

    public static function on(string $method, callable $handler): void
    {
        self::$handlers[$method] = $handler;
    }

    public static function reset(): void
    {
        self::$handlers = [];
        self::$calls = [];
    }

    /**
     * @return array<int, array{string, array}> the calls received, as [method, arguments]
     */
    public static function calls(): array
    {
        return self::$calls;
    }

    public function isConfigured(): bool
    {
        return (bool) self::answer(__FUNCTION__, [], true);
    }

    public function getForms(): array
    {
        return self::answer(__FUNCTION__, [], []);
    }

    public function getFormPayments(string $formType, string $formSlug, array $params): \stdClass
    {
        return self::answer(__FUNCTION__, [$formType, $formSlug, $params]);
    }

    public function getFormDetails(string $formType, string $formSlug): \stdClass
    {
        return self::answer(__FUNCTION__, [$formType, $formSlug]);
    }

    public function getPayment(string $paymentId): \stdClass
    {
        return self::answer(__FUNCTION__, [$paymentId]);
    }

    /**
     * @param mixed $default
     *
     * @return mixed
     */
    private static function answer(string $method, array $arguments, $default = null)
    {
        self::$calls[] = [$method, $arguments];
        if (isset(self::$handlers[$method])) {
            return (self::$handlers[$method])(...$arguments);
        }
        if (null === $default) {
            throw new \LogicException(sprintf('The test did not say what HelloassoClient::%s() answers.', $method));
        }

        return $default;
    }
}
