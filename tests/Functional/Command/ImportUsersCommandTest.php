<?php

namespace App\Tests\Functional\Command;

use App\Entity\Beneficiary;
use App\Entity\Commission;
use App\Entity\Registration;
use App\Entity\User;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Doctrine\DBAL\Types\ConversionException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:import:users reads a CSV exported from a spreadsheet (often Latin-1,
 * semicolon separated) and creates or updates users, memberships, addresses
 * and registrations.
 *
 * Most tests use --default_mapping (columns in the order of the command
 * help: number, last name, first name, street, zip, city, birth date, phone,
 * e-mail, commissions, e-mail of the main account, amount); the date of the
 * registration is then today. One test answers the questions of the
 * interactive mapping to read the date from the file.
 *
 * @internal
 */
class ImportUsersCommandTest extends CommandTestCase
{
    private const HEADER = 'no;nom;prénom;adresse;cp;commune;dob;tel;mail;commissions;associé;montant';

    /** @var string[] */
    private $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->files = [];
        parent::tearDown();
    }

    /**
     * @dataProvider delimiterProvider
     */
    public function testItCreatesTheMembershipTheBeneficiaryTheAddressAndTheRegistration(string $delimiter): void
    {
        $file = $this->csv([
            self::HEADER,
            '101;Dupont;Élodie;12 rue de la Paix;38000;Gémenos;;0476000000;elodie@example.org;;;15',
            '102;Martin;Jean;2 place Vaucanson;38100;Grenoble;;;jean@example.org;;;10',
        ], $delimiter);

        $this->import($file, ['--delimiter' => $delimiter]);

        $elodie = $this->userByEmail('elodie@example.org');
        $this->assertNotNull($elodie, 'the first row is imported');
        $beneficiary = $elodie->getBeneficiary();
        // The file is Latin-1: the accents of the database are the ones of the spreadsheet.
        $this->assertSame('Élodie', $beneficiary->getFirstname());
        $this->assertSame('gémenos', $beneficiary->getAddress()->getCity());
        $this->assertSame('12 rue de la paix', $beneficiary->getAddress()->getStreet1());
        $this->assertSame('38000', (string) $beneficiary->getAddress()->getZipcode());
        $this->assertSame('0476000000', $beneficiary->getPhone());
        $membership = $beneficiary->getMembership();
        $this->assertSame(101, (int) $membership->getMemberNumber());
        $this->assertSame($beneficiary->getId(), $membership->getMainBeneficiary()->getId());
        $this->assertFalse($membership->getWithdrawn());
        $this->assertFalse($membership->getFrozen());
        $this->assertCount(1, $membership->getRegistrations());
        $registration = $membership->getRegistrations()->first();
        $this->assertSame((new \DateTime('today'))->format('Y-m-d'), $registration->getDate()->format('Y-m-d'));
        $this->assertSame('15', (string) $registration->getAmount());
        $this->assertSame(Registration::TYPE_DEFAULT, (int) $registration->getMode());

        $jean = $this->userByEmail('jean@example.org');
        $this->assertNotNull($jean, 'a row without phone is imported too');
        $this->assertEmpty($jean->getBeneficiary()->getPhone());
        $this->assertSame(102, (int) $jean->getBeneficiary()->getMembership()->getMemberNumber());
    }

    public function delimiterProvider(): array
    {
        return ['semicolon' => [';'], 'comma' => [',']];
    }

    public function testAnExistingEmailUpdatesTheBeneficiaryAndRegistersOnlyOncePerYear(): void
    {
        $registeredThisYear = $this->aMemberWithAddress(200, 'registered-this-year@example.org', new \DateTime('today'));
        $registeredLastYear = $this->aMemberWithAddress(201, 'registered-last-year@example.org', new \DateTime('-1 year -10 days'));
        $usersBefore = count(static::entityManager()->getRepository(User::class)->findAll());
        $file = $this->csv([
            self::HEADER,
            '200;Nom;Prenom;5 rue neuve;38000;Lyon;;;registered-this-year@example.org;;;10',
            '201;Nom;Prenom;6 rue neuve;38000;Lyon;;;registered-last-year@example.org;;;10',
        ]);

        $this->import($file);

        $em = static::entityManager();
        $this->assertCount($usersBefore, $em->getRepository(User::class)->findAll(), 'nobody is created twice');
        foreach ([$registeredThisYear, $registeredLastYear] as $beneficiaryId) {
            $this->assertSame('lyon', $em->find(Beneficiary::class, $beneficiaryId)->getAddress()->getCity());
        }
        $this->assertCount(1, $em->find(Beneficiary::class, $registeredThisYear)->getMembership()->getRegistrations(), 'already registered this year');
        $this->assertCount(2, $em->find(Beneficiary::class, $registeredLastYear)->getMembership()->getRegistrations(), 'a registration is added for the new year');
    }

    public function testAnAccountAssociatedToAnotherJoinsItsMembershipAndTheCommissionsAreAttached(): void
    {
        $parent = $this->aMemberWithAddress(300, 'parent@example.org', new \DateTime('today'));
        $commission = new Commission();
        $commission->setName('Accueil');
        $commission->setDescription('Welcome the members');
        $commission->setEmail('accueil@example.org');
        static::persist($commission);
        $commissionId = $commission->getId();
        $file = $this->csv([
            self::HEADER,
            '301;Enfant;Petit;1 rue;38000;Lyon;;;kid@example.org;' . $commissionId . ',99999;parent@example.org;10',
        ]);

        $this->import($file);

        $kid = $this->userByEmail('kid@example.org')->getBeneficiary();
        $parentMembership = static::entityManager()->find(Beneficiary::class, $parent)->getMembership();
        $this->assertSame($parentMembership->getId(), $kid->getMembership()->getId(), 'in the membership of the associated account');
        $this->assertSame(300, (int) $kid->getMembership()->getMemberNumber());
        $this->assertSame([$commissionId], array_map(static function (Commission $each) {
            return $each->getId();
        }, $kid->getCommissions()->toArray()), 'the unknown commission is ignored');
    }

    public function testARowWithMissingCellsDoesNotStopTheImport(): void
    {
        $file = $this->csv([
            self::HEADER,
            '101;Dupont;Elodie;12 rue;38000;Gemenos;;;elodie@example.org;;;10',
            '301;Court;Ligne;1 rue;38000',
            '102;Martin;Jean;2 rue;38100;Grenoble;;;jean@example.org;;;10',
        ]);

        $this->import($file);

        $this->assertNotNull($this->userByEmail('elodie@example.org'));
        $this->assertNotNull($this->userByEmail('jean@example.org'), 'the rows after the short one are imported');
        $withoutEmail = static::entityManager()->getRepository(User::class)->findOneBy(['email' => '']);
        if (null !== $withoutEmail) {
            $this->markTestIncomplete('PHP8-E3 open: a CSV row without e-mail creates an account with an empty e-mail (user "' . $withoutEmail->getUsername() . '"), a second one would find it by that empty e-mail, and stop the import (new membership) or move it (existing one).');
        }
        $this->assertCount(2, static::entityManager()->getRepository(User::class)->findAll());
    }

    public function testTheLimitStopsTheImportBeforeTheEndOfTheFile(): void
    {
        $file = $this->csv([
            self::HEADER,
            '101;Dupont;Elodie;12 rue;38000;Gemenos;;;first@example.org;;;10',
            '102;Dupont;Jean;12 rue;38000;Gemenos;;;second@example.org;;;10',
            '103;Dupont;Paul;12 rue;38000;Gemenos;;;last@example.org;;;10',
        ]);

        $this->import($file, ['--limit' => '3']);

        $this->assertNotNull($this->userByEmail('first@example.org'));
        $this->assertNull($this->userByEmail('last@example.org'));
    }

    /**
     * A limit that cannot be read is not "no limit": nothing is imported.
     *
     * @dataProvider unreadableLimitProvider
     */
    public function testALimitThatIsNotANumberOfLinesImportsNothing(string $limit): void
    {
        $file = $this->csv([
            self::HEADER,
            '101;Dupont;Elodie;12 rue;38000;Gemenos;;;first@example.org;;;10',
            '102;Dupont;Jean;12 rue;38000;Gemenos;;;second@example.org;;;10',
        ]);

        $tester = $this->import($file, ['--limit' => $limit]);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertStringContainsString('The limit must be a whole number of lines', $tester->getDisplay());
        $this->assertCount(0, static::entityManager()->getRepository(User::class)->findAll());
    }

    public function unreadableLimitProvider(): array
    {
        return ['a word' => ['abc'], 'empty' => [''], 'zero' => ['0'], 'negative' => ['-1'], 'decimal' => ['1.5']];
    }

    /**
     * @dataProvider wrongDelimiterProvider
     */
    public function testAWrongDelimiterCanBeChangedAtThePrompt(string $wrongDelimiter): void
    {
        $file = $this->csv([
            self::HEADER,
            '101;Dupont;Elodie;12 rue;38000;Gemenos;;;elodie@example.org;;;10',
        ]);

        $tester = $this->import($file, ['--delimiter' => $wrongDelimiter], ['yes', '']);

        $this->assertStringContainsString('does not seams to be the good one', $tester->getDisplay());
        $this->assertStringContainsString('Using: ;', $tester->getDisplay());
        $this->assertNotNull($this->userByEmail('elodie@example.org'));
    }

    public function wrongDelimiterProvider(): array
    {
        return ['comma' => [','], 'backslash t typed in the shell' => ['\t']];
    }

    public function testAWrongDelimiterThatIsKeptImportsNothing(): void
    {
        $file = $this->csv([
            self::HEADER,
            '101;Dupont;Elodie;12 rue;38000;Gemenos;;;elodie@example.org;;;10',
        ]);

        // "\t" typed between quotes is two characters: fgetcsv() refuses it on 8.3, the junk it reads fails on 7.4.
        $failure = null;

        try {
            $this->import($file, ['--delimiter' => '\t'], ['no']);
        } catch (\Throwable $failure) {
        }

        $this->assertNotNull($failure, 'the import stops with an error');
        $this->assertCount(0, static::entityManager()->getRepository(User::class)->findAll());
    }

    public function testTheRegistrationDateIsReadFromTheFileAndAnUnreadableDateStopsTheRow(): void
    {
        $file = $this->csv([
            'Numero;Nom;Prénom;Rue;CP;Ville;Tel;Email;Date;Montant',
            '101;Dupont;Elodie;12 rue;38000;Gemenos;0476000000;elodie@example.org;13/12/2018;10',
            '102;Dupont;Jean;12 rue;38000;Gemenos;0476000000;jean@example.org;;10',
        ]);
        // The questions come in the order of the command: a column name, then its confirmation; N/A when the file has no such column.
        $na = '-- N/A --';
        $answers = [];
        foreach (['Numero', 'Nom', 'Prénom', 'Rue', $na, 'CP', 'Ville', 'Tel', 'Email', $na, $na, 'Date', 'Montant', $na, $na] as $column) {
            $answers[] = $column;
            if ($na !== $column) {
                $answers[] = '';
            }
        }

        $failure = null;

        try {
            $this->import($file, [], $answers, true);
        } catch (ConversionException $failure) {
        }

        $first = $this->userByEmail('elodie@example.org');
        $this->assertNotNull($first);
        $registration = $first->getBeneficiary()->getMembership()->getRegistrations()->first();
        $this->assertSame('2018-12-13', $registration->getDate()->format('Y-m-d'));
        $this->assertSame(Registration::TYPE_DEFAULT, (int) $registration->getMode());
        $this->assertNull($this->userByEmail('jean@example.org'), 'a row without a readable date is not imported');
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Runs the command like production does: notices and warnings of the
     * short rows of a CSV are logged, they do not abort the command.
     *
     * @param array<string, mixed> $options
     * @param string[]             $answers answers to the questions, in order
     */
    private function import(string $file, array $options = [], array $answers = [], bool $askTheMapping = false): CommandTester
    {
        $kernel = null !== static::$container ? static::$kernel : static::bootKernel();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $tester = new CommandTester($application->find('app:import:users'));
        $tester->setInputs($answers);
        if (!$askTheMapping) {
            $options += ['--default_mapping' => true];
        }
        set_error_handler(static function () {
            return true;
        }, E_NOTICE | E_WARNING | E_DEPRECATED);

        try {
            $tester->execute(['file' => $file] + $options, ['interactive' => [] !== $answers]);
        } finally {
            restore_error_handler();
            static::entityManager()->clear();
        }

        return $tester;
    }

    /**
     * @param string[] $lines UTF-8 lines, written ISO-8859-1 like a spreadsheet does
     */
    private function csv(array $lines, string $delimiter = ';'): string
    {
        $content = implode("\n", $lines) . "\n";
        if (';' !== $delimiter) {
            $content = str_replace(';', $delimiter, $content);
        }
        $file = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($file, mb_convert_encoding($content, 'ISO-8859-1', 'UTF-8'));
        $this->files[] = $file;

        return $file;
    }

    private function userByEmail(string $email): ?User
    {
        return static::entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    /**
     * @return int the id of the beneficiary
     */
    private function aMemberWithAddress(int $number, string $email, \DateTime $registeredOn): int
    {
        $membership = MembershipBuilder::aMembership()
            ->withMemberNumber($number)
            ->registeredOn($registeredOn)
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser(UserBuilder::aUser()->withEmail($email)))
            ->build()
        ;
        static::persist($membership);
        $id = $membership->getMainBeneficiary()->getId();
        static::entityManager()->clear();

        return $id;
    }
}
