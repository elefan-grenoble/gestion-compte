<?php

namespace App\Tests\Functional\Migrations;

use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Tests\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The upgrade of a database in service from the 1.47.2 to this version, with
 * the command of the upgrade guide.
 *
 * The 1.47.2 used doctrine/migrations 2, whose table only held the date of a
 * migration ("20231208160832"): the migrations already played must be
 * recognised, or all of them would run again on a database full of data. Its
 * four newer migrations mix DDL, which commits by itself, and data, which makes
 * PHP 8 fail when the tool then commits a transaction that is over.
 *
 * It works in a database of its own, created next to the test database and
 * dropped at the end.
 *
 * @internal
 */
class UpgradeFrom147Test extends KernelTestCase implements SkipDatabaseRollback
{
    private const LAST_MIGRATION_OF_147 = 'app\Migrations\Version20231208160832';

    /** @var array{0: null|string, 1: null|string} DATABASE_URL of the suite, in and */
    private $databaseUrl;

    /** @var null|string */
    private $database;

    protected function setUp(): void
    {
        static::bootKernel();
        $connection = $this->connection();
        $current = $connection->getDatabase();
        $this->databaseUrl = [$_ENV['DATABASE_URL'] ?? null, $_SERVER['DATABASE_URL'] ?? null];
        $database = $current . '_from_147';

        try {
            $connection->executeStatement(sprintf('DROP DATABASE IF EXISTS `%s`', $database));
            $connection->executeStatement(sprintf('CREATE DATABASE `%s`', $database));
        } catch (DriverException $e) {
            // 1044: access denied to the database. Any other failure is one.
            if (1044 !== (int) $e->getErrorCode()) {
                throw $e;
            }
            $this->markTestSkipped('The database user may not create another database: ' . $e->getMessage());
        }
        $this->database = $database;

        $url = (string) ($_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL']);
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = str_replace('/' . $current . '?', '/' . $database . '?', $url . (false === strpos($url, '?') ? '?' : ''));
        static::ensureKernelShutdown();
        static::bootKernel();
        $this->assertSame($database, $this->connection()->getDatabase(), 'Never migrate the database of the suite.');
    }

    protected function tearDown(): void
    {
        try {
            if (null !== $this->database) {
                $this->connection()->executeStatement(sprintf('DROP DATABASE IF EXISTS `%s`', $this->database));
            }
        } finally {
            // Even when the drop fails: the next tests must not run on this database.
            [$env, $server] = $this->databaseUrl;
            if (null === $env) {
                unset($_ENV['DATABASE_URL']);
            } else {
                $_ENV['DATABASE_URL'] = $env;
            }
            if (null === $server) {
                unset($_SERVER['DATABASE_URL']);
            } else {
                $_SERVER['DATABASE_URL'] = $server;
            }

            parent::tearDown();
        }
    }

    public function testADatabaseInServiceIsUpgradedWithoutLosingAnything(): void
    {
        $this->buildADatabaseOf147();
        [$shiftId, $beneficiaryId] = $this->fillItAsInService();

        $output = $this->migrate();

        // Only the newer migrations ran, and the older ones are known in the new format.
        $versions = $this->connection()->fetchFirstColumn('SELECT version FROM migration_versions ORDER BY version');
        $this->assertCount(count(glob(dirname(__DIR__, 3) . '/src/Migrations/Version*.php')), $versions, $output);
        $this->assertContains(self::LAST_MIGRATION_OF_147, $versions);
        foreach ($versions as $version) {
            $this->assertStringStartsWith('app\Migrations\Version', $version);
        }
        $this->assertSame(
            '2024-01-01 00:00:00',
            $this->connection()->fetchOne('SELECT executed_at FROM migration_versions WHERE version = ?', [self::LAST_MIGRATION_OF_147]),
            'It was not played again.'
        );

        // The data is still there, readable by the entities of this version.
        $em = static::$kernel->getContainer()->get('doctrine')->getManager();
        $shift = $em->find(Shift::class, $shiftId);
        $this->assertSame('2026-01-05 09:00', $shift->getStart()->format('Y-m-d H:i'));
        $this->assertSame($beneficiaryId, $shift->getShifter()->getId());
        $this->assertFalse($shift->isNewBeneficiaryOnly(), 'An existing shift is open to everybody.');
        $beneficiary = $em->find(Beneficiary::class, $beneficiaryId);
        $this->assertSame('Éloïse', $beneficiary->getFirstname());
        $this->assertSame(147, (int) $beneficiary->getMembership()->getMemberNumber());
        $this->assertSame(180, $beneficiary->getMembership()->getShiftTimeCount());
        $this->assertSame('15,50', $beneficiary->getMembership()->getLastRegistration()->getAmount());
        $this->assertSame(['ROLE_ADMIN', 'ROLE_USER'], $beneficiary->getUser()->getRoles());
        $this->assertSame('Texte de la coop', $this->connection()->fetchOne("SELECT content FROM dynamic_content WHERE code = 'HOME_TOP'"));

        // What the newer migrations created is what the entities expect (older tables have known differences).
        $differences = preg_grep(
            '/\b(email_log|mail_queue_run|new_beneficiary_only)\b/',
            (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata(), true)
        );
        // Told that MariaDB is MySQL (serverVersion=5.7), Doctrine wants to set again every default that is already NULL.
        $differences = array_filter($differences, function (string $sql): bool {
            return !$this->onlySetsNullDefaultsAgain($sql);
        });
        $this->assertSame([], array_values($differences));

        // The new content exists once.
        $this->assertSame(1, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM dynamic_content WHERE code = 'REREGISTRATION_MESSAGE'"));

        // Playing the command again, as each deployment does, changes nothing.
        $this->migrate();
        $this->assertCount(count($versions), $this->connection()->fetchFirstColumn('SELECT version FROM migration_versions'));
        $this->assertSame(1, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM dynamic_content WHERE code = 'REREGISTRATION_MESSAGE'"));
    }

    /**
     * The schema of the 1.47.2, whose 99 migrations are the first ones of this
     * version, and the table its own version of doctrine/migrations kept.
     */
    private function buildADatabaseOf147(): void
    {
        $this->migrate(self::LAST_MIGRATION_OF_147);

        // It stored the name of the class without its "Version" prefix.
        $versions = array_map(static function (string $version): string {
            return substr($version, strlen('app\Migrations\Version'));
        }, $this->connection()->fetchFirstColumn('SELECT version FROM migration_versions'));
        $this->assertCount(99, $versions, 'The 1.47.2 has 99 migrations.');

        $this->connection()->executeStatement('DROP TABLE migration_versions');
        $this->connection()->executeStatement(
            'CREATE TABLE migration_versions (version VARCHAR(191) NOT NULL, executed_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', '
            . 'PRIMARY KEY(version)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB'
        );
        foreach ($versions as $version) {
            $this->connection()->insert('migration_versions', ['version' => $version, 'executed_at' => '2024-01-01 00:00:00']);
        }

        // The tool remembers the state of its table for the time of a process.
        static::ensureKernelShutdown();
        static::bootKernel();
    }

    /**
     * @return array{0: int, 1: int} id of a booked shift, id of its shifter
     */
    private function fillItAsInService(): array
    {
        $now = '2024-02-01 10:00:00';
        $userId = $this->insert('fos_user', [
            'username' => 'eloise', 'username_canonical' => 'eloise', 'email' => 'eloise@example.org', 'email_canonical' => 'eloise@example.org',
            'enabled' => 1, 'password' => 'hash', 'roles' => serialize(['ROLE_ADMIN']),
        ]);
        $membershipId = $this->insert('membership', ['member_number' => 147, 'created_at' => $now]);
        $beneficiaryId = $this->insert('beneficiary', [
            'user_id' => $userId, 'membership_id' => $membershipId, 'lastname' => 'Dupré', 'firstname' => 'Éloïse', 'created_at' => $now,
        ]);
        $this->connection()->update('membership', ['main_beneficiary_id' => $beneficiaryId], ['id' => $membershipId]);
        $this->insert('registration', ['membership_id' => $membershipId, 'date' => $now, 'created_at' => $now, 'amount' => '15,50', 'mode' => 1]);
        $jobId = $this->insert('job', ['name' => 'Épicerie', 'color' => '#ffffff', 'created_at' => $now]);
        $shiftId = $this->insert('shift', [
            'job_id' => $jobId, 'shifter_id' => $beneficiaryId, 'start' => '2026-01-05 09:00:00', 'end' => '2026-01-05 12:00:00', 'created_at' => $now,
        ]);
        $this->insert('time_log', ['membership_id' => $membershipId, 'shift_id' => $shiftId, 'created_at' => $now, 'time' => 180, 'type' => 1]);
        $this->connection()->update('dynamic_content', ['content' => 'Texte de la coop'], ['code' => 'HOME_TOP']);

        return [$shiftId, $beneficiaryId];
    }

    /**
     * Whether the statement only sets NULL again as the default of columns,
     * leaving each of them of the type it already has.
     */
    private function onlySetsNullDefaultsAgain(string $sql): bool
    {
        if (!preg_match('/^ALTER TABLE (\w+) (CHANGE .+)$/', $sql, $alter)) {
            return false;
        }
        foreach (explode(', ', $alter[2]) as $clause) {
            if (!preg_match('/^CHANGE (\w+) \1 (\w+)(\(\d+\))? DEFAULT NULL$/', $clause, $change)) {
                return false;
            }
            $column = $this->connection()->fetchAssociative(
                'SELECT data_type AS type, column_type AS full_type, is_nullable AS nullable FROM information_schema.columns'
                . ' WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$alter[1], $change[1]]
            );
            // Without a length in the statement, the display width of MariaDB ("int(11)") does not count.
            $inPlace = isset($change[3]) ? $column['full_type'] : $column['type'];
            // The statement would say UNSIGNED: an unsigned column is one it changes.
            if ('YES' !== $column['nullable'] || strtolower($change[2] . ($change[3] ?? '')) !== $inPlace || false !== strpos($column['full_type'], 'unsigned')) {
                return false;
            }
        }

        return true;
    }

    private function insert(string $table, array $data): int
    {
        $this->connection()->insert($table, $data);

        return (int) $this->connection()->lastInsertId();
    }

    private function migrate(string $version = 'latest'): string
    {
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $output = new BufferedOutput();

        $input = new ArrayInput(['command' => 'doctrine:migrations:migrate', 'version' => $version]);
        $input->setInteractive(false);
        $exitCode = $application->run($input, $output);
        $display = $output->fetch();
        $this->assertSame(0, $exitCode, $display);

        return $display;
    }

    private function connection(): Connection
    {
        return static::$kernel->getContainer()->get('doctrine.dbal.default_connection');
    }
}
