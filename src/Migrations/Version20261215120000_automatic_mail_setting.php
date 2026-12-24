<?php

declare(strict_types=1);

namespace app\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * What the admin changed in the automatic mails (disabled, subject, body).
 */
final class Version20261215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add automatic_mail_setting (automatic mails disabled or rewritten in the admin)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql('CREATE TABLE automatic_mail_setting (id INT AUTO_INCREMENT NOT NULL, updated_by_id INT DEFAULT NULL, code VARCHAR(64) NOT NULL, enabled TINYINT(1) DEFAULT 1 NOT NULL, subject VARCHAR(255) DEFAULT NULL, body LONGTEXT DEFAULT NULL, updated_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_CE60A49D77153098 (code), INDEX IDX_CE60A49D896DBBDE (updated_by_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE automatic_mail_setting ADD CONSTRAINT FK_CE60A49D896DBBDE FOREIGN KEY (updated_by_id) REFERENCES fos_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql('DROP TABLE automatic_mail_setting');
    }
}
