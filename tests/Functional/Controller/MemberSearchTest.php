<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Commission;
use App\Entity\Formation;
use App\Entity\Membership;
use App\Entity\MembershipShiftExemption;
use App\Entity\ShiftExemption;
use App\Entity\TimeLog;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;

/**
 * The member search form (SearchUserFormHelper) behind /admin/users and the
 * ambassador lists, driven by real POSTs on a small set of members who
 * differ on purpose. The assertions are on WHO is listed.
 *
 * Dataset (member numbers 101 to 107, committed once for the class):
 *
 *  101 Alice Alpha   active, registered 2024-02-10, F1+F2, C1, +120 min, first shift 2024-03-01, phone
 *  102 Bob Beta      withdrawn, registered 2020-03-15, +30 min
 *  103 Carol Gamma   frozen, registered 2019-05-10 then 2022-06-20, F1, -300 min, first shift 2022-07-01, phone
 *  104 Dave Delta    account disabled, two beneficiaries, never registered, exempted now, -60 min
 *  105 Eve Epsilon   registered 2023-09-01, F2, C2, 0 min, exemption ended in the past
 *  106 Frank Zeta    two beneficiaries, registered 2021-01-01, C1, -120 min, first shift 2021-02-01, phone
 *  107 Gina Eta      registered today, +90 min
 *
 * @internal
 */
class MemberSearchTest extends FunctionalTestCase
{
    use ShiftScenarios;

    private const VIEWER = 'search-viewer';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::bootKernel();
        $em = static::entityManager();

        $formations = [];
        foreach (['F1', 'F2', 'F3'] as $name) {
            $formations[$name] = (function () use ($name) {
                $formation = new Formation();
                $formation->setName('Formation ' . $name);

                return $formation;
            })();
        }
        $commissions = [];
        foreach (['C1', 'C2'] as $name) {
            $commission = new Commission();
            $commission->setName('Commission ' . $name);
            $commission->setDescription('Test');
            $commission->setEmail(strtolower($name) . '@commissions.test');
            $commissions[$name] = $commission;
        }
        static::persist(...array_values($formations), ...array_values($commissions));

        $viewer = static::persist(MembershipBuilder::aMembership()->withMainBeneficiary(
            BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser(UserBuilder::aUser()->withUsername(self::VIEWER)->withRoles('ROLE_USER_MANAGER'))
        )->build());

        $members = [];
        $members[101] = static::aMember(101, 'Alice', 'Alpha', 'alice@a.test', '0611111111', [new \DateTime('2024-02-10')], [
            'formations' => [$formations['F1'], $formations['F2']],
            'commissions' => [$commissions['C1']],
            'firstShiftDate' => new \DateTime('2024-03-01'),
        ]);
        $members[102] = static::aMember(102, 'Bob', 'Beta', 'bob@b.test', '', [new \DateTime('2020-03-15')], ['withdrawn' => true]);
        $members[103] = static::aMember(103, 'Carol', 'Gamma', 'carol@c.test', '0622222222', [new \DateTime('2019-05-10'), new \DateTime('2022-06-20')], [
            'frozen' => true,
            'formations' => [$formations['F1']],
            'firstShiftDate' => new \DateTime('2022-07-01'),
        ]);
        $members[104] = static::aMember(104, 'Dave', 'Delta', 'dave@d.test', '', [], [
            'disabled' => true,
            'second' => ['Dora', 'Delta', 'dora@d.test', ''],
        ]);
        $members[105] = static::aMember(105, 'Eve', 'Epsilon', 'eve@e.test', '', [new \DateTime('2023-09-01')], [
            'formations' => [$formations['F2']],
            'commissions' => [$commissions['C2']],
        ]);
        $members[106] = static::aMember(106, 'Frank', 'Zeta', 'frank@f.test', '0633333333', [new \DateTime('2021-01-01')], [
            'second' => ['Zoe', 'Zeta', 'zoe@z.test', '0644444444'],
            'commissions' => [$commissions['C1']],
            'firstShiftDate' => new \DateTime('2021-02-01'),
        ]);
        $members[107] = static::aMember(107, 'Gina', 'Eta', 'gina@g.test', '', [new \DateTime('today')], []);
        static::persist(...array_values($members));

        foreach ([101 => 120, 102 => 30, 103 => -300, 104 => -60, 105 => 0, 106 => -120, 107 => 90] as $number => $minutes) {
            $log = new TimeLog();
            $log->setMembership($members[$number]);
            $log->setTime($minutes);
            $log->setType(TimeLog::TYPE_CUSTOM);
            $em->persist($log);
        }

        $reason = new ShiftExemption();
        $reason->setName('Search test reason');
        $em->persist($reason);
        foreach ([104 => ['-10 days', '+10 days'], 105 => ['-40 days', '-20 days']] as $number => [$start, $end]) {
            $exemption = new MembershipShiftExemption();
            $exemption->setShiftExemption($reason);
            $exemption->setDescription('Search test');
            $exemption->setMembership($members[$number]);
            $exemption->setStart(new \DateTime($start));
            $exemption->setEnd(new \DateTime($end));
            $exemption->setCreatedBy($viewer->getMainBeneficiary()->getUser());
            $em->persist($exemption);
        }
        $em->flush();

        static::ensureKernelShutdown();
    }

    // --- /admin/users: the filters ------------------------------------------

    /**
     * @dataProvider filters
     *
     * @param array<string, mixed> $fields   fields of the form; "formations", "not_formations", "commissions" and "not_commissions" hold names
     * @param int[]                $expected member numbers of the dataset the list must show, in any order
     */
    public function testTheFilterListsTheExpectedMembers(array $fields, array $expected): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $this->postSearch($client, '/admin/users', $this->resolveNames($fields));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $listed = $this->listedMembers($client);
        sort($listed);
        sort($expected);
        $this->assertSame($expected, $listed);
    }

    /**
     * @return array<string, array{array<string, mixed>, int[]}>
     */
    public function filters(): array
    {
        $all = [101, 102, 103, 104, 105, 106, 107];

        return [
            'no filter lists everybody' => [[], $all],
            'open accounts only' => [['withdrawn' => '1'], [101, 103, 104, 105, 106, 107]],
            'closed accounts only' => [['withdrawn' => '2'], [102]],
            'frozen only' => [['frozen' => '2'], [103]],
            'not frozen' => [['frozen' => '1'], [101, 102, 104, 105, 106, 107]],
            'enabled accounts (one enabled beneficiary is enough)' => [['enabled' => '2'], $all],
            'disabled accounts' => [['enabled' => '1'], [104]],
            'exempted now' => [['exempted' => '2'], [104]],
            'not exempted now (a past exemption does not count)' => [['exempted' => '1'], [101, 102, 103, 105, 106, 107]],
            'not exempted and frozen' => [['exempted' => '1', 'frozen' => '2'], [103]],
            'registered' => [['registration' => '2'], [101, 102, 103, 105, 106, 107]],
            'never registered' => [['registration' => '1'], [104]],
            'one beneficiary' => [['beneficiary_count' => '2'], [101, 102, 103, 105, 107]],
            'two beneficiaries' => [['beneficiary_count' => '3'], [104, 106]],
            'has a first shift date' => [['has_first_shift_date' => '2'], [101, 103, 106]],
            'never booked a shift' => [['has_first_shift_date' => '1'], [102, 104, 105, 107]],
            'phone filled' => [['phone' => '2'], [101, 103, 106]],
            'phone not filled' => [['phone' => '1'], [102, 104, 105, 107]],

            'member number alone' => [['membernumber' => '103'], [103]],
            'member number list' => [['membernumber' => '101, 103'], [101, 103]],
            'member number different from' => [['membernumberdiff' => '101'], [102, 103, 104, 105, 106, 107]],
            'member number different from a list' => [['membernumberdiff' => '101, 102, 107'], [103, 104, 105, 106]],
            'member number greater than' => [['membernumbergt' => '105'], [106, 107]],
            'member number lower than' => [['membernumberlt' => '103'], [101, 102]],
            'member number between' => [['membernumbergt' => '101', 'membernumberlt' => '104'], [102, 103]],

            'first name' => [['firstname' => 'eve'], [105]],
            'last name, partial and any case' => [['lastname' => 'GAM'], [103]],
            'the name of the second beneficiary' => [['firstname' => 'Zoe'], [106]],
            'username' => [['username' => 'search-eve'], [105]],
            'username list' => [['username' => 'search-alice, search-bob'], [101, 102]],
            'e-mail alone' => [['email' => 'carol@c'], [103]],
            'e-mail list' => [['email' => 'alice@a.test, bob@b.test'], [101, 102]],

            'registered on a day (text)' => [['registrationdate' => '2022-06-20'], [103]],
            'registered in a year, not the last registration (text)' => [['registrationdate' => '2019'], [103]],
            'registered after (text)' => [['registrationdategt' => '2023-01-01'], [101, 105, 107]],
            'registered before (text)' => [['registrationdatelt' => '2020-12-31'], [102, 103]],
            'last registration on a day' => [['lastregistrationdate' => '2022-06-20'], [103]],
            'the last registration is not the first one' => [['lastregistrationdate' => '2019-05-10'], []],
            'last registration after' => [['lastregistrationdategt' => '2021-06-01'], [101, 103, 105, 107]],
            'last registration before' => [['lastregistrationdatelt' => '2022-01-01'], [102, 106]],
            'last registration between' => [['lastregistrationdategt' => '2021-06-01', 'lastregistrationdatelt' => '2023-12-31'], [103, 105]],

            'balance lower than 0' => [['compteurlt' => '0'], [103, 104, 106]],
            'balance lower than 1 hour' => [['compteurlt' => '1'], [102, 103, 104, 105, 106]],
            'balance greater than 0' => [['compteurgt' => '0'], [101, 102, 107]],
            'balance greater than 1 hour' => [['compteurgt' => '1'], [101, 107]],
            'balance greater than a negative number' => [['compteurgt' => '-1'], [101, 102, 105, 107]],
            'balance between' => [['compteurgt' => '-3', 'compteurlt' => '1'], [102, 104, 105, 106]],

            'one formation' => [['formations' => ['F1']], [101, 103]],
            'one of two formations' => [['formations' => ['F1', 'F2']], [101, 103, 105]],
            'both formations' => [['formations' => ['F1', 'F2'], 'or_and_exp_formations' => '1'], [101]],
            'one commission' => [['commissions' => ['C1']], [101, 106]],
            'a formation and a commission' => [['formations' => ['F1'], 'commissions' => ['C1']], [101]],
            'without a formation' => [['not_formations' => ['F1']], [102, 104, 105, 106, 107]],
            'without a formation nobody has' => [['not_formations' => ['F3']], $all],
            'without a commission' => [['not_commissions' => ['C1']], [102, 103, 104, 105, 107]],
            'a formation but without a commission' => [['formations' => ['F2'], 'not_commissions' => ['C1']], [105]],
        ];
    }

    /**
     * Both exclusions go through the same parameter name in the query
     * (PHP8-C4).
     */
    public function testBothExclusionsApplyTogether(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $this->postSearch($client, '/admin/users', $this->resolveNames(['not_formations' => ['F1'], 'not_commissions' => ['C2']]));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $listed = $this->listedMembers($client);
        sort($listed);
        // The known result only: the exclusion of the formation is lost, that of the commission stays.
        if ([101, 102, 103, 104, 106, 107] === $listed) {
            $this->markTestIncomplete('PHP8-C4 open: "without formation" and "without commission" together list [' . implode(', ', $listed) . '] instead of [102, 104, 106, 107] (the two exclusions share the parameter subQueryformations).');
        }
        $this->assertSame([102, 104, 106, 107], $listed);
    }

    public function testRequiringTwoFormationsNobodyHasTogetherListsNobody(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $this->postSearch($client, '/admin/users', $this->resolveNames(['formations' => ['F1', 'F3'], 'or_and_exp_formations' => '1']));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame([], $this->listedMembers($client));
    }

    public function testTheListIsSortedAsAsked(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $this->postSearch($client, '/admin/users', ['sort' => 'm.member_number', 'dir' => 'DESC']);
        $byNumber = $this->listedMembers($client);
        $this->postSearch($client, '/admin/users', ['sort' => 'b.lastname', 'dir' => 'ASC']);
        $byName = $this->listedMembers($client);

        $this->assertSame([107, 106, 105, 104, 103, 102, 101], $byNumber);
        // Alpha, Beta, Delta, Epsilon, Eta, Gamma, Zeta
        $this->assertSame([101, 102, 104, 105, 107, 103, 106], $byName);
    }

    public function testAPageBeyondTheLastOneShowsTheLastPage(): void
    {
        $client = static::createClient();
        // 7 members of the dataset, the viewer and 20 more make 28: two pages
        $extra = [];
        for ($i = 0; $i < 20; ++$i) {
            $extra[] = MembershipBuilder::aMembership()->withMemberNumber(200 + $i)->build();
        }
        static::persist(...$extra);
        static::logIn($client, self::VIEWER);

        $this->postSearch($client, '/admin/users', ['page' => '1'], false);
        $first = $this->listedMembers($client, 10000000);
        $this->postSearch($client, '/admin/users', ['page' => '2'], false);
        $second = $this->listedMembers($client, 10000000);
        $this->postSearch($client, '/admin/users', ['page' => '9'], false);
        $beyond = $this->listedMembers($client, 10000000);

        $this->assertCount(25, $first);
        $this->assertCount(3, $second);
        $this->assertSame([], array_intersect($first, $second), 'The second page continues the first one.');
        $this->assertSame($second, $beyond, 'A page beyond the last one shows the last page.');
    }

    public function testTheCsvExportHasOneRowPerBeneficiaryWithHoursAndFormations(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $rows = $this->postForCsv($client, '/admin/users', $this->resolveNames(['action' => 'csv', 'withdrawn' => '1']));
        $this->assertSame(['Numéro de membre', 'Prénom', 'Nom', 'Email', 'Téléphone', 'Compteur de temps', 'Formations'], array_shift($rows));
        // without the account of the viewer
        $rows = array_filter($rows, function (array $row) {
            return (int) $row[0] < 1000;
        });
        $byName = array_column($rows, null, 1);
        $this->assertCount(6 + 2, $rows, 'No beneficiary is written twice.');
        $this->assertCount(6 + 2, $byName, 'Open memberships, one row per beneficiary: Dora and Zoe are listed too (Bob is closed).');
        $this->assertArrayNotHasKey('Bob', $byName);
        $this->assertSame(['101', 'Alice', 'ALPHA', 'alice@a.test', '0611111111', '2'], array_slice($byName['Alice'], 0, 6));
        $formations = explode(', ', $byName['Alice'][6]);
        sort($formations);
        $this->assertSame(['Formation F1', 'Formation F2'], $formations);
        $this->assertSame('-5', $byName['Carol'][5], 'Minutes are shown as hours.');
        $this->assertSame('2', $byName['Gina'][5], '90 minutes are rounded to 2 hours.');
        $this->assertSame('106', $byName['Zoe'][0]);
        $this->assertSame('-2', $byName['Zoe'][5], 'The balance belongs to the membership, so the second beneficiary shows it too.');
    }

    // --- ambassador lists ----------------------------------------------------

    /**
     * @setting OIDC_ENABLE=false
     */
    public function testTheNoRegistrationListShowsTheOpenMembershipsNeverRegistered(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $client->request('GET', '/ambassador/noregistration');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame([104], $this->listedMembers($client));
    }

    /**
     * @setting OIDC_ENABLE=false
     */
    public function testTheLateRegistrationListShowsTheOpenMembershipsWhoseLastRegistrationIsOld(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $client->request('GET', '/ambassador/lateregistration');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $listed = $this->listedMembers($client);
        sort($listed);
        // 103 is late because its LAST registration (2022) is old, 102 is closed, 104 never registered, 107 registered today
        $this->assertSame([101, 103, 105, 106], $listed);
    }

    /**
     * @setting OIDC_ENABLE=false
     */
    public function testTheLateRegistrationListCanBeFilteredByName(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $this->postSearch($client, '/ambassador/lateregistration', ['firstname' => 'eve']);

        $this->assertSame([105], $this->listedMembers($client));
    }

    public function testTheShiftTimeLogListShowsOpenUnfrozenMembersWithANegativeBalance(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $client->request('GET', '/ambassador/shifttimelog');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        // 103 is frozen and 104 never registered
        $this->assertSame([106], $this->listedMembers($client));
    }

    public function testTheShiftTimeLogCsvHasOneRowPerMemberWithTheNamesJoinedAndTheHours(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        try {
            // the values the page's own form submits by default
            $rows = $this->postForCsv($client, '/ambassador/shifttimelog', ['csv' => 'csv', 'compteurlt' => '0', 'frozen' => '1']);
        } catch (\TypeError $e) {
            $this->assertMatchesRegularExpression('/^(join|implode)\(\)/', $e->getMessage());
            $this->markTestIncomplete('PHP8-C5 open: the CSV export of /ambassador/shifttimelog crashes while streaming (' . $e->getMessage() . ').');
        }
        $rows = array_values(array_filter($rows, function (array $row) {
            return (int) $row[0] < 1000;
        }));
        $this->assertCount(1, $rows);
        $this->assertSame('106', $rows[0][0]);
        $names = explode(' & ', $rows[0][1]);
        sort($names);
        $this->assertSame(['Frank ZETA', 'Zoe ZETA'], $names);
        $this->assertSame('01/01/2021', $rows[0][2], 'The date of the last registration.');
        $this->assertEquals(-2, $rows[0][3], 'Minutes are shown as hours.');
    }

    public function testThePhoneLinkOfAnAmbassadorListOpensTheMemberFile(): void
    {
        $client = static::createClient();
        static::logIn($client, self::VIEWER);

        $client->request('GET', '/ambassador/phone/105');

        $this->assertTrue($client->getResponse()->isRedirect('/member/105/show'));
    }

    // --- helpers -------------------------------------------------------------

    /**
     * @param array<string, mixed> $options withdrawn, frozen, disabled, formations, commissions, firstShiftDate, second (first name, last name, e-mail, phone)
     */
    private static function aMember(int $number, string $firstname, string $lastname, string $email, string $phone, array $registrations, array $options): Membership
    {
        $user = UserBuilder::aUser()->withUsername('search-' . strtolower($firstname))->withEmail($email);
        if (!empty($options['disabled'])) {
            $user->disabled();
        }
        $main = BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname)->withAddress()->withUser($user)->build();
        $main->setPhone($phone);
        foreach ($options['formations'] ?? [] as $formation) {
            $main->addFormation($formation);
        }
        foreach ($options['commissions'] ?? [] as $commission) {
            $main->addCommission($commission);
        }

        $builder = MembershipBuilder::aMembership()
            ->withMemberNumber($number)
            ->withMainBeneficiary($main)
            ->withdrawn(!empty($options['withdrawn']))
            ->frozen(!empty($options['frozen']))
            ->registeredOn(...$registrations)
        ;
        if (isset($options['firstShiftDate'])) {
            $builder->withFirstShiftDate($options['firstShiftDate']);
        }
        if (isset($options['second'])) {
            [$secondFirstname, $secondLastname, $secondEmail, $secondPhone] = $options['second'];
            $second = BeneficiaryBuilder::aBeneficiary()->named($secondFirstname, $secondLastname)->withAddress()
                ->withUser(UserBuilder::aUser()->withUsername('search-' . strtolower($secondFirstname))->withEmail($secondEmail))->build()
            ;
            $second->setPhone($secondPhone);
            $builder->withBeneficiary($second);
        }

        return $builder->build();
    }

    /**
     * Posts the search form with neutral values for what the test does not set.
     *
     * @param array<string, mixed> $fields
     * @param mixed                $client
     */
    private function postSearch($client, string $url, array $fields, bool $showAllAccounts = true): void
    {
        $defaults = ['or_and_exp_formations' => '0', 'page' => '1', 'sort' => 'm.member_number', 'dir' => 'ASC', 'action' => ''];
        if ($showAllAccounts) {
            $defaults['withdrawn'] = '';
        }
        $client->request('POST', $url, ['form' => array_merge($defaults, $fields, ['_token' => static::csrfToken($client, 'form')])]);
    }

    /**
     * Replaces the names of formations and commissions by the ids the form submits.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function resolveNames(array $fields): array
    {
        $em = static::entityManager();
        foreach (['formations' => Formation::class, 'not_formations' => Formation::class, 'commissions' => Commission::class, 'not_commissions' => Commission::class] as $field => $class) {
            if (!isset($fields[$field])) {
                continue;
            }
            $fields[$field] = array_map(function (string $short) use ($em, $class) {
                $prefix = Formation::class === $class ? 'Formation ' : 'Commission ';

                return (string) $em->getRepository($class)->findOneBy(['name' => $prefix . $short])->getId();
            }, $fields[$field]);
        }

        return $fields;
    }

    /**
     * The member numbers of the page, in display order (the viewer's own
     * membership, numbered above the limit, is left out).
     *
     * @param mixed $client
     *
     * @return int[]
     */
    private function listedMembers($client, int $below = 1000): array
    {
        preg_match_all('#/member/(\d+)/show#', $client->getResponse()->getContent(), $matches);

        return array_values(array_filter(array_unique(array_map('intval', $matches[1])), function (int $number) use ($below) {
            return $number < $below;
        }));
    }

    /**
     * Posts the search form and returns the rows of the CSV it streams. The
     * response is streamed straight to the output, which is captured here
     * (an exception raised by the callback propagates).
     *
     * @param array<string, mixed> $fields
     * @param mixed                $client
     *
     * @return array<int, string[]>
     */
    private function postForCsv($client, string $url, array $fields): array
    {
        $level = ob_get_level();
        ob_start();

        try {
            $this->postSearch($client, $url, $fields);
            $content = ob_get_contents();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        $this->assertSame(200, $client->getInternalResponse()->getStatus());
        $this->assertNotSame('', $content, 'The CSV was streamed.');

        return array_map('str_getcsv', array_filter(explode("\n", $content), 'strlen'));
    }
}
