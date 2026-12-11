<?php

declare(strict_types=1);

namespace app\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The message shown to a member whose membership expires soon becomes a dynamic content.
 */
final class Version20261204120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the dynamic content of the re-registration message (home page)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'Migration can only be executed safely on \'mysql\'.');

        // the content is the message that was written in the code until now
        $this->addSql(
            'INSERT INTO dynamic_content (code, type, name, description, content, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
            [
                'REREGISTRATION_MESSAGE',
                'general',
                'Message de ré-adhésion',
                'Bandeau d\'accueil quand l\'adhésion expire dans moins de 28 jours (vide : aucun bandeau). '
                . 'Variables : {{ remainingDays }}, {{ expirationDate|date_fr_long }}',
                "Ton adhésion expire dans {{ remainingDays }} jours.\n\n"
                . 'Tu peux ré-adhérer en ligne par carte bancaire ou bien au bureau des membres par chèque, espèce ou {{ local_currency_name }}.',
            ]
        );
    }

    public function down(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql("DELETE FROM dynamic_content WHERE code = 'REREGISTRATION_MESSAGE'");
    }
}
