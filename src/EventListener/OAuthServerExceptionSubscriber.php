<?php

namespace App\EventListener;

use OAuth2\OAuth2ServerException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Answers an error of the OAuth2 server with the response the server wrote
 * for it (status and JSON body of the OAuth2 specification).
 *
 * The authorization page lets such an error out when the member has already
 * allowed the client: without this, a refused scope would be a 500.
 */
class OAuthServerExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onKernelException'];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if ($exception instanceof OAuth2ServerException) {
            $event->setResponse($exception->getHttpResponse());
        }
    }
}
