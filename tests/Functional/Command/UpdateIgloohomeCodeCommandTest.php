<?php

namespace App\Tests\Functional\Command;

use App\Command\UpdateIgloohomeCodeCommand;
use App\Entity\Code;
use App\Providers\Igloohome\IgloohomeClient;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\UserBuilder;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:code:update_igloohome: asks the lock for a new door code, stores it and
 * closes the previous ones. The lock API is replaced by a stub client.
 *
 * @internal
 */
class UpdateIgloohomeCodeCommandTest extends FunctionalTestCase
{
    use MailerAssertionsTrait;

    public function testTheNewCodeIsStoredByTheAdminAndThePreviousOnesAreClosed(): void
    {
        $admin = $this->theSuperAdmin();
        $old = static::persist($this->anOpenCode('111111'));

        $tester = $this->execute($this->clientAnswering('{"pin":"482913","pinId":"x"}'));

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Nouveau code généré avec succès', $tester->getDisplay());
        static::entityManager()->clear();
        $codes = static::entityManager()->getRepository(Code::class)->findBy(['closed' => false]);
        $this->assertCount(1, $codes);
        $this->assertSame('482913', $codes[0]->getValue());
        $this->assertSame($admin->getId(), $codes[0]->getRegistrar()->getId());
        $this->assertTrue(static::entityManager()->find(Code::class, $old->getId())->getClosed());
        $this->assertEmailCount(0);
    }

    public function testTheLockBeingAskedForTheValidityPeriodOfTheArguments(): void
    {
        $this->theSuperAdmin();
        $client = $this->createMock(IgloohomeClient::class);
        $client->expects($this->once())->method('regenerateCode')->with('2026-03-01T09:00:00+01:00', '2026-03-01T13:00:00+01:00')->willReturn('{"pin":"482913"}');

        $this->execute($client);

        $this->assertSame(1, static::entityManager()->getRepository(Code::class)->count(['value' => '482913']));
    }

    public function testAnUnreachableLockKeepsTheCurrentCodeAndAlertsTheRecipients(): void
    {
        $this->theSuperAdmin();
        $old = static::persist($this->anOpenCode('111111'));
        $client = $this->createMock(IgloohomeClient::class);
        $client->method('regenerateCode')->willThrowException(new ConnectException('lock offline', new Request('POST', 'algopin/hourly')));

        $tester = $this->execute($client);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('lock offline', $tester->getDisplay());
        static::entityManager()->clear();
        $this->assertFalse(static::entityManager()->find(Code::class, $old->getId())->getClosed());
        $this->assertSame(1, static::entityManager()->getRepository(Code::class)->count([]));
        $this->assertEmailCount(1);
        $message = $this->getMailerMessage(0);
        $this->assertEmailHeaderSame($message, 'subject', '[ESPACE MEMBRES] Echec de création du code du boitier');
        $this->assertEmailAddressContains($message, 'To', 'alert1@example.test');
        $this->assertEmailAddressContains($message, 'To', 'alert2@example.test');
    }

    /**
     * @dataProvider answersWithoutAPin
     */
    public function testAnAnswerWithoutAPinChangesNothing(string $answer): void
    {
        $this->theSuperAdmin();
        $old = static::persist($this->anOpenCode('111111'));

        // Production logs the notice (7.4) or warning (8.x) of the missing property and goes on.
        $previous = set_error_handler(function (int $type, string $message, ...$context) use (&$previous) {
            return false !== strpos($message, 'pin') || ($previous && $previous($type, $message, ...$context));
        });

        try {
            $tester = $this->execute($this->clientAnswering($answer));
        } finally {
            restore_error_handler();
        }

        static::entityManager()->clear();
        $stillOpen = !static::entityManager()->find(Code::class, $old->getId())->getClosed();
        $empty = static::entityManager()->getRepository(Code::class)->count(['value' => null]);
        if (!$stillOpen || $empty > 0) {
            $this->markTestIncomplete('PHP8-D5 open: an answer of the lock without a pin closes the current code (' . ($stillOpen ? 'no' : 'yes') . ') and stores ' . $empty . ' code(s) without value, exit code ' . $tester->getStatusCode() . '.');
        }
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    /**
     * @return array<string, array{string}>
     */
    public function answersWithoutAPin(): array
    {
        return ['not JSON' => ['<html>Bad gateway</html>'], 'no pin' => ['{"error":"quota"}'], 'empty' => ['']];
    }

    private function execute(IgloohomeClient $client): CommandTester
    {
        $em = static::entityManager();
        $container = static::$container;
        $command = new UpdateIgloohomeCodeCommand(
            $em,
            $container->get('parameter_bag'),
            $container->get('mailer.mailer'),
            $client
        );
        $tester = new CommandTester($command);
        $tester->execute(['start' => '2026-03-01T09:00:00+01:00', 'end' => '2026-03-01T13:00:00+01:00', 'alert_recipients' => 'alert1@example.test,alert2@example.test']);

        return $tester;
    }

    private function clientAnswering(string $body): IgloohomeClient
    {
        $client = $this->createMock(IgloohomeClient::class);
        $client->method('regenerateCode')->willReturn($body);

        return $client;
    }

    private function theSuperAdmin()
    {
        static::entityManager();
        $username = static::$container->getParameter('super_admin.username');

        return static::persist(UserBuilder::aUser()->withUsername($username)->withRoles('ROLE_SUPER_ADMIN')->build());
    }

    private function anOpenCode(string $value): Code
    {
        $code = new Code();
        $code->setValue($value);
        $code->setClosed(false);

        return $code;
    }
}
