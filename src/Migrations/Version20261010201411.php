<?php

declare(strict_types=1);

namespace app\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261010201411 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Nouvelle table pour stocker la configuration de l'application";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE setting (setting_key VARCHAR(255) NOT NULL, value VARCHAR(255) DEFAULT NULL, PRIMARY KEY(setting_key)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB ROW_FORMAT = DYNAMIC');

        // An existing instance keeps the values of the environment variables these settings replace
        $mainColor = $this->env('MAIN_COLOR');
        if (null !== $mainColor) {
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $mainColor)) {
                $this->insertSetting('main_color', $mainColor);
            } else {
                $this->write(sprintf('MAIN_COLOR "%s" is not a #RRGGBB colour: the default colour is used, set it again on /superadmin/settings', $mainColor));
            }
        }

        $displayGauge = $this->env('DISPLAY_GAUGE');
        if (null !== $displayGauge) {
            $this->insertSetting('display_gauge', filter_var($displayGauge, FILTER_VALIDATE_BOOLEAN));
        }
    }

    public function down(Schema $schema): void
    {
        // the previous code reads MAIN_COLOR and DISPLAY_GAUGE again, still in the .env of the instance
        $this->addSql('DROP TABLE setting');
    }

    private function env(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? null;

        return is_string($value) && '' !== trim($value) ? trim($value) : null;
    }

    /**
     * @param mixed $value stored as JSON, as SettingsManager does
     */
    private function insertSetting(string $key, $value): void
    {
        $this->addSql('INSERT INTO setting (setting_key, value) VALUES (:key, :value)', ['key' => $key, 'value' => json_encode($value)]);
    }
}
