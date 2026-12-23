<?php

namespace App\Tests\Support\Kernel;

/**
 * For KernelTestCase classes: boots FakeRemoteServicesKernel instead of the
 * application kernel, and forgets what the fakes were told after each test.
 *
 * @internal
 */
trait UsesFakeRemoteServices
{
    protected static function createKernel(array $options = [])
    {
        $configured = static::$class;
        static::$class = FakeRemoteServicesKernel::class;

        try {
            return parent::createKernel($options);
        } finally {
            static::$class = $configured;
        }
    }

    protected function tearDown(): void
    {
        FakeHelloassoClient::reset();
        parent::tearDown();
    }
}
