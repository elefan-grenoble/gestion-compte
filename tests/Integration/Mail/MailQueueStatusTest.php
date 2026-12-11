<?php

namespace App\Tests\Integration\Mail;

use App\Mail\MailQueueStatus;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The last run of app:mail:send-pending, kept in the database.
 *
 * @internal
 */
class MailQueueStatusTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection()->executeStatement('DELETE FROM mail_queue_run');
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement('DELETE FROM mail_queue_run');
        parent::tearDown();
    }

    public function testTheQueueIsOnlyUsedWhileTheCommandRuns(): void
    {
        $status = new MailQueueStatus($this->connection(), true);
        $this->assertFalse($status->shouldQueue(), 'The command never ran: nobody would send the queue.');

        $status->touch();
        $this->assertTrue($status->shouldQueue());

        $status->touch();
        $this->assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM mail_queue_run'), 'One row, updated at each run.');

        $status->reset();
        $this->assertFalse($status->shouldQueue());
    }

    public function testTheQueueIsNotUsedWhenItIsSwitchedOffOrTheCommandStoppedRunning(): void
    {
        $off = new MailQueueStatus($this->connection(), false);
        $off->touch();
        $this->assertFalse($off->shouldQueue());

        $this->connection()->executeStatement('UPDATE mail_queue_run SET last_run = ?', [time() - MailQueueStatus::MAX_AGE - 1]);
        $this->assertFalse((new MailQueueStatus($this->connection(), true))->shouldQueue());
    }

    public function testAnotherProcessSeesTheRun(): void
    {
        // The command (cron container) and the page (php container) only share the database.
        (new MailQueueStatus($this->connection(), true))->touch();

        $this->assertTrue((new MailQueueStatus($this->connection(), true))->shouldQueue());
    }

    private function connection(): Connection
    {
        return static::$container->get('doctrine.dbal.default_connection');
    }
}
