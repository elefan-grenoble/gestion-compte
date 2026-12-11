<?php

namespace App\Mail;

use Doctrine\DBAL\Connection;

/**
 * Tells whether the mails written by an admin should wait in the queue of the
 * background sending (sent by the crontab: command app:mail:send-pending) or
 * be sent during the request.
 *
 * MAIL_QUEUE_ENABLED=1 is not enough: a mail put in the queue of an
 * installation whose crontab does not run the command would wait for ever. So
 * the command leaves the time of its last run in the database (table
 * mail_queue_run, shared by the web and cron containers of a Docker
 * installation), and the queue is only used while that run is recent. Without
 * crontab everything goes on as before.
 */
class MailQueueStatus
{
    /** The command runs every minute: five minutes without a run means that the crontab is not there. */
    public const MAX_AGE = 300;

    private const ROW = 1;

    /** @var Connection */
    private $connection;

    /** @var bool */
    private $enabled;

    public function __construct(Connection $connection, bool $enabled)
    {
        $this->connection = $connection;
        $this->enabled = $enabled;
    }

    /**
     * The command is running: remember it.
     */
    public function touch(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO mail_queue_run (id, last_run) VALUES (:id, :now) ON DUPLICATE KEY UPDATE last_run = :now',
            ['id' => self::ROW, 'now' => time()]
        );
    }

    public function lastRun(): ?\DateTimeImmutable
    {
        $lastRun = $this->connection->fetchOne('SELECT last_run FROM mail_queue_run WHERE id = ?', [self::ROW]);

        return false === $lastRun || null === $lastRun ? null : (new \DateTimeImmutable())->setTimestamp((int) $lastRun);
    }

    /**
     * Whether the mails of an admin go to the queue: wanted (MAIL_QUEUE_ENABLED)
     * and the command ran recently. When the table cannot be read (migration
     * not played yet), the mails are sent at once.
     */
    public function shouldQueue(): bool
    {
        if (!$this->enabled) {
            return false;
        }

        try {
            $lastRun = $this->lastRun();
        } catch (\Throwable $e) {
            return false;
        }

        return null !== $lastRun && time() - $lastRun->getTimestamp() <= self::MAX_AGE;
    }

    /**
     * Forgets the last run (tests).
     */
    public function reset(): void
    {
        $this->connection->executeStatement('DELETE FROM mail_queue_run WHERE id = ?', [self::ROW]);
    }
}
