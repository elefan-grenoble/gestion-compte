<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Gives the errors of the JSON API (/api/v1) that no controller answers the
 * format of the others, {"error": {"code": "...", "message": "..."}}: a path
 * or an id that matches no route (404), a missing role (403), a method the
 * route does not accept (405)... Without it they are HTML error pages.
 *
 * Not concerned: the 401 of a missing or invalid token, answered by the OAuth
 * firewall in its own format, and an unexpected error (500), left to Symfony.
 */
class ApiErrorSubscriber implements EventSubscriberInterface
{
    public const PATH_PREFIX = '/api/v1/';

    /** A stable identifier the caller can test, by HTTP status. */
    private const CODES = [
        400 => 'bad_request',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
    ];

    private const MESSAGES = [
        400 => 'Bad request.',
        403 => 'The user of the token is not allowed to do this.',
        404 => 'No such resource.',
        405 => 'Method not allowed.',
    ];

    public static function getSubscribedEvents()
    {
        return [
            // after the security (which turns a refusal into a 403) and the logging, before the error page
            KernelEvents::EXCEPTION => ['onKernelException', -64],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof HttpExceptionInterface
            || 0 !== strpos($event->getRequest()->getPathInfo(), self::PATH_PREFIX)) {
            return;
        }

        $status = $exception->getStatusCode();
        $event->setResponse(new JsonResponse(
            ['error' => [
                'code' => self::CODES[$status] ?? 'http_error',
                'message' => self::MESSAGES[$status] ?? 'The request failed.',
            ]],
            $status,
            // "Allow" of a 405...
            $exception->getHeaders()
        ));
    }
}
