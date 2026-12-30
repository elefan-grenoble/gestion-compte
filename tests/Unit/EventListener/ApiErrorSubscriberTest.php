<?php

namespace App\Tests\Unit\EventListener;

use App\EventListener\ApiErrorSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Every error of the JSON API has the same format, the ones no controller
 * answers too (no route, missing role, wrong method).
 *
 * @internal
 *
 * @covers \App\EventListener\ApiErrorSubscriber
 */
class ApiErrorSubscriberTest extends TestCase
{
    /**
     * @dataProvider httpErrorsProvider
     */
    public function testAnHttpErrorOfTheApiIsAJsonError(\Throwable $exception, int $status, string $code): void
    {
        $event = $this->handle('/api/v1/shifts/abc', $exception);

        $response = $event->getResponse();
        $this->assertNotNull($response);
        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame('application/json', $response->headers->get('Content-Type'));
        $body = json_decode($response->getContent(), true);
        $this->assertSame(['error'], array_keys($body));
        $this->assertSame(['code', 'message'], array_keys($body['error']));
        $this->assertSame($code, $body['error']['code']);
        $this->assertNotSame('', $body['error']['message']);
    }

    public function httpErrorsProvider(): array
    {
        return [
            'no route' => [new NotFoundHttpException('No route found for "GET /api/v1/shifts/abc"'), 404, 'not_found'],
            'missing role' => [new AccessDeniedHttpException('Access Denied.'), 403, 'forbidden'],
            'wrong method' => [new MethodNotAllowedHttpException(['GET']), 405, 'method_not_allowed'],
            'bad request' => [new HttpException(400), 400, 'bad_request'],
            'another status' => [new HttpException(410), 410, 'http_error'],
        ];
    }

    public function testTheMessageOfTheExceptionIsNotGivenAway(): void
    {
        $event = $this->handle('/api/v1/shifts/abc', new NotFoundHttpException('App\Entity\Shift object not found by the @ParamConverter annotation.'));

        $this->assertStringNotContainsString('ParamConverter', $event->getResponse()->getContent());
    }

    public function testAWrongMethodStillSaysWhichOnesAreAllowed(): void
    {
        $event = $this->handle('/api/v1/shifts', new MethodNotAllowedHttpException(['GET', 'HEAD']));

        $this->assertSame('GET, HEAD', $event->getResponse()->headers->get('Allow'));
    }

    /**
     * @dataProvider otherPathsProvider
     */
    public function testTheErrorsOfTheRestOfTheApplicationAreLeftAlone(string $path): void
    {
        $event = $this->handle($path, new NotFoundHttpException());

        $this->assertNull($event->getResponse());
    }

    public function otherPathsProvider(): array
    {
        return [
            'a page' => ['/shift/123'],
            'the user of an OAuth client' => ['/api/oauth/user'],
            'the user of GitLab' => ['/api/v4/user'],
            'a look-alike' => ['/api/v10/shifts'],
        ];
    }

    public function testAnUnexpectedErrorIsLeftToSymfony(): void
    {
        $event = $this->handle('/api/v1/shifts', new \RuntimeException('boom'));

        $this->assertNull($event->getResponse());
    }

    private function handle(string $path, \Throwable $exception): ExceptionEvent
    {
        $event = new ExceptionEvent(
            $this->createMock(HttpKernelInterface::class),
            Request::create($path),
            HttpKernelInterface::MASTER_REQUEST,
            $exception
        );

        (new ApiErrorSubscriber())->onKernelException($event);

        return $event;
    }
}
