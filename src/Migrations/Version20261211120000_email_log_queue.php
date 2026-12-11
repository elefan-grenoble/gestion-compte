<?php

declare(strict_types=1);

namespace app\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The mails waiting for the background sending are kept in the mail history,
 * and the last run of the sending command in mail_queue_run.
 */
final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add email_log.queued_message (the mail waiting for the background sending) and mail_queue_run (last run of app:mail:send-pending)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql('ALTER TABLE email_log ADD queued_message LONGTEXT DEFAULT NULL');
        $this->addSql('CREATE TABLE mail_queue_run (id INT NOT NULL, last_run INT NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'Migration can only be executed safely on \'mysql\'.');

        // The waiting mails only exist in queued_message: dropping it would lose them.
        $waiting = (int) $this->connection->fetchOne("SELECT COUNT(id) FROM email_log WHERE status = 'queued'");
        $this->abortIf($waiting > 0, sprintf('%d mail(s) still wait in the queue: let app:mail:send-pending send them (or set MAIL_QUEUE_ENABLED=0 and wait) before going back.', $waiting));

        $this->addSql('DROP TABLE mail_queue_run');
        $this->addSql('ALTER TABLE email_log DROP COLUMN queued_message');
    }
}
