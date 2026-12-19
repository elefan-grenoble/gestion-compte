<?php

namespace App\EventListener;

use OAuth2\OAuth2ServerException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Answers an error of the OAuth2 server with the response the server wrote
 * for it: a redirection to the client with the error, or a status and a JSON
 * body when there is no checked URI to redirect to.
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
