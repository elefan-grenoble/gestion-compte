<?php

namespace App\Tests\Unit\EventListener;

use App\EventListener\LoginPageCacheSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The subscriber is registered on the kernel response. The headers it sets
 * are tested by tests/Functional/Security/LoginCsrfTest.
 *
 * @internal
 */
class LoginPageCacheSubscriberTest extends TestCase
{
    public function testItListensToTheKernelResponse(): void
    {
        $this->assertSame(
            [KernelEvents::RESPONSE => 'onKernelResponse'],
            LoginPageCacheSubscriber::getSubscribedEvents()
        );
    }
}
