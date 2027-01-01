<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Membership;
use App\Entity\TimeLog;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Sorting the member lists (/admin/users and the ambassador pages) by a click
 * on a column header, which fills the hidden "sort" and "dir" fields.
 *
 * Three members, numbered 9001 to 9003, whose order differs for every column.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class MemberListSortTest extends FunctionalTestCase
{
    use ShiftScenarios;

    private const ADMIN_LIST = '/admin/users';
    private const NO_REGISTRATION = '/ambassador/noregistration';
    private const LATE_REGISTRATION = '/ambassador/lateregistration';
    private const LATE_SHIFTS = '/ambassador/shifttimelog';
    private const FIXED_WITHOUT_POSITION = '/ambassador/beneficiary_fixe_without_periodposition';

    /** Member numbers in ascending order of each column a list offers. */
    private const ASCENDING = [
        'm.member_number' => [9001, 9002, 9003],
        'u.username' => [9002, 9003, 9001],
        'b.firstname' => [9003, 9001, 9002],
        'b.lastname' => [9001, 9003, 9002],
        'u.email' => [9002, 9001, 9003],
        'r.date' => [9003, 9002, 9001],
        'time' => [9002, 9003, 9001],
    ];

    /**
     * @dataProvider listProvider
     */
    public function testEveryColumnHeaderSortsTheListBothWays(string $path, array $columns): void
    {
        $this->withFlyAndFixed(function () use ($path, $columns): void {
            $client = $this->aViewerOf($path);

            $offered = $client->request('GET', $path)->filterXPath('//th[@data-col]')->extract(['data-col']);
            $this->assertSame($columns, $offered, 'The headers the page offers.');

            foreach ($columns as $column) {
                if (self::NO_REGISTRATION === $path && 'r.date' === $column) {
                    continue; // nobody has a date on this list
                }
                $this->assertSame(self::ASCENDING[$column], $this->listed($client, $path, $column, 'ASC'), $column . ' ASC');
                $this->assertSame(array_reverse(self::ASCENDING[$column]), $this->listed($client, $path, $column, 'DESC'), $column . ' DESC');
            }
        });
    }

    /**
     * @dataProvider listProvider
     */
    public function testAnyOtherSortGivesTheDefaultOrder(string $path, array $columns, string $defaultColumn, string $defaultDirection): void
    {
        $this->withFlyAndFixed(function () use ($path, $defaultColumn, $defaultDirection): void {
            $client = $this->aViewerOf($path);

            $default = self::ASCENDING[$defaultColumn];
            if ('DESC' === $defaultDirection) {
                $default = array_reverse($default);
            }

            foreach (['b.phone', 'unknown', ''] as $column) {
                foreach (['ASC', 'DESC'] as $direction) {
                    $listed = $this->listed($client, $path, $column, $direction);
                    if (self::NO_REGISTRATION === $path) {
                        sort($listed); // default sort on a date nobody has: any order
                        $this->assertSame([9001, 9002, 9003], $listed);
                    } else {
                        $this->assertSame($default, $listed, sprintf('"%s" %s', $column, $direction));
                    }
                }
            }

            foreach (['', 'desc', 'RAND()'] as $direction) {
                $this->assertNotSame([], $this->listed($client, $path, 'b.firstname', $direction));
            }
        });
    }

    public function listProvider(): array
    {
        $ambassador = ['m.member_number', 'b.firstname', 'b.lastname', 'r.date', 'time'];

        return [
            'admin' => [self::ADMIN_LIST, ['m.member_number', 'u.username', 'b.firstname', 'b.lastname', 'u.email', 'r.date'], 'm.member_number', 'ASC'],
            'no registration' => [self::NO_REGISTRATION, $ambassador, 'r.date', 'DESC'],
            'late registration' => [self::LATE_REGISTRATION, $ambassador, 'r.date', 'DESC'],
            'late shifts' => [self::LATE_SHIFTS, $ambassador, 'time', 'ASC'],
            'fixed without position' => [self::FIXED_WITHOUT_POSITION, $ambassador, 'm.member_number', 'ASC'],
        ];
    }

    /**
     * An unknown column falls back to the default column AND direction, a
     * known one keeps its place when only the direction is unknown.
     */
    public function testAnUnknownDirectionKeepsTheColumn(): void
    {
        $client = $this->aViewerOf(self::ADMIN_LIST);

        $this->assertSame(self::ASCENDING['b.firstname'], $this->listed($client, self::ADMIN_LIST, 'b.firstname', 'sideways'));
        $this->assertSame(array_reverse(self::ASCENDING['b.firstname']), $this->listed($client, self::ADMIN_LIST, 'b.firstname', 'desc'));
    }

    /**
     * Three members and a logged-in user manager, himself on none of the
     * lists: his membership is closed.
     */
    private function aViewerOf(string $path): KernelBrowser
    {
        $client = static::createClient();
        $registered = self::NO_REGISTRATION !== $path;

        $first = $this->aMember(9001, 'sort-c', 'Bea', 'Alpha', 'm2@sort.test', '30', $registered ? '2021-05-01' : null);
        $second = $this->aMember(9002, 'sort-a', 'Zoe', 'Gamma', 'm1@sort.test', '10', $registered ? '2020-05-01' : null);
        $third = $this->aMember(9003, 'sort-b', 'Ada', 'Beta', 'm3@sort.test', '20', $registered ? '2019-05-01' : null);
        static::persist(
            $first,
            $second,
            $third,
            $this->aTimeLog($first, -60),
            $this->aTimeLog($second, -180),
            $this->aTimeLog($third, -120)
        );

        $viewer = static::persist(
            MembershipBuilder::aMembership()
                ->withdrawn()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles('ROLE_USER_MANAGER')))
                ->build()
        )->getMainBeneficiary()->getUser();
        static::logIn($client, $viewer);

        return $client;
    }

    private function aMember(int $number, string $username, string $firstname, string $lastname, string $email, string $phone, ?string $registeredOn): Membership
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()
            ->named($firstname, $lastname)
            ->withUser(UserBuilder::aUser()->withUsername($username)->withEmail($email))
            ->build()
        ;
        $beneficiary->setPhone($phone);

        $builder = MembershipBuilder::aMembership()->withMemberNumber($number)->withMainBeneficiary($beneficiary);
        null === $registeredOn ? $builder->registeredOn() : $builder->registeredOn(new \DateTime($registeredOn));

        return $builder->build();
    }

    private function aTimeLog(Membership $membership, int $minutes): TimeLog
    {
        $log = new TimeLog();
        $log->setMembership($membership);
        $log->setType(TimeLog::TYPE_CUSTOM);
        $log->setTime($minutes);

        return $log;
    }

    /**
     * Posts the search form as a click on a header does.
     *
     * @return int[] the member numbers listed, in the order of the page
     */
    private function listed(KernelBrowser $client, string $path, string $column, string $direction): array
    {
        $crawler = $client->request('POST', $path, ['form' => [
            'withdrawn' => '1',
            'page' => '1',
            'sort' => $column,
            'dir' => $direction,
            'compteurlt' => '0',
            '_token' => static::csrfToken($client, 'form'),
        ]]);
        $this->assertSame(200, $client->getResponse()->getStatusCode(), sprintf('Sorting %s by "%s" "%s".', $path, $column, $direction));

        return $crawler->filterXPath('//tr[starts-with(@id, "member_")]')->each(static function (Crawler $row): int {
            preg_match('/\b900\d\b/', $row->text(), $matches);

            return (int) ($matches[0] ?? 0);
        });
    }

    private function withFlyAndFixed(callable $callable): void
    {
        static::withEnv(['USE_FLY_AND_FIXED' => 'true', 'FLY_AND_FIXED_ENTITY_FLYING' => 'Beneficiary'], $callable);
    }
}
