<?php

namespace App\Tests\Unit\Command;

use App\Command\UpdateHelloAssoPaymentsCommand;
use App\Providers\Helloasso\HelloassoClient;
use App\Providers\Helloasso\HelloassoPaymentHandler;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;

/**
 * app:member:update_payments browses the payments of the HelloAsso form, from
 * "now minus the delay", page after page, and hands each page to the payment
 * handler. The HelloAsso client is replaced by a fake: no network.
 *
 * @internal
 */
class UpdateHelloAssoPaymentsCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    public function testItReadsEveryPageSinceTheDelayAndSavesThem(): void
    {
        Carbon::setTestNow('2030-03-15 12:00:00');
        $calls = [];
        $client = $this->createMock(HelloassoClient::class);
        $client->method('getFormPayments')->willReturnCallback(static function (string $type, string $slug, array $params) use (&$calls) {
            $calls[] = [$type, $slug, $params];

            return (object) [
                'pagination' => (object) ['totalPages' => 3],
                'data' => [(object) ['id' => 'payment-' . $params['page']]],
            ];
        });
        $saved = [];
        $handler = $this->createMock(HelloassoPaymentHandler::class);
        $handler->method('savePayments')->willReturnCallback(static function (array $payments) use (&$saved) {
            $saved[] = $payments[0]->id;

            return [];
        });

        $tester = $this->tester($client, $handler);
        $tester->execute(['--delay' => '1 month']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Searching from 2030-02-15', $tester->getDisplay());
        $this->assertSame(['payment-1', 'payment-2', 'payment-3'], $saved);
        $this->assertSame([1, 2, 3], array_column(array_column($calls, 2), 'page'));
        $this->assertSame(['2030-02-15'], array_values(array_unique(array_column(array_column($calls, 2), 'from'))));
        $this->assertSame(['Membership', 'my-form'], [$calls[0][0], $calls[0][1]]);
    }

    public function testAnEmptyAnswerIsOnePageOfNothing(): void
    {
        $client = $this->createMock(HelloassoClient::class);
        $client->expects($this->once())->method('getFormPayments')->willReturn((object) [
            'pagination' => (object) ['totalPages' => 0],
            'data' => [],
        ]);
        $handler = $this->createMock(HelloassoPaymentHandler::class);
        $handler->expects($this->once())->method('savePayments')->with([])->willReturn([]);

        $tester = $this->tester($client, $handler);
        $tester->execute(['--delay' => '1 week']);

        $this->assertSame(0, $tester->getStatusCode());
    }

    /**
     * @dataProvider unusableDelayProvider
     */
    public function testADelayThatCannotBeReadStopsBeforeCallingHelloAsso(array $input): void
    {
        $client = $this->createMock(HelloassoClient::class);
        $client->expects($this->never())->method('getFormPayments');
        $handler = $this->createMock(HelloassoPaymentHandler::class);
        $handler->expects($this->never())->method('savePayments');

        $this->expectException(\Throwable::class);

        $this->tester($client, $handler)->execute($input);
    }

    public function unusableDelayProvider(): array
    {
        return ['french word' => [['--delay' => '1 mois']], 'omitted' => [[]]];
    }

    private function tester(HelloassoClient $client, HelloassoPaymentHandler $handler): CommandTester
    {
        $params = $this->createMock(ContainerBagInterface::class);
        $params->method('get')->with('helloasso_campaign_slug')->willReturn('my-form');

        return new CommandTester(new UpdateHelloAssoPaymentsCommand($client, $handler, $params, new NullLogger()));
    }
}
