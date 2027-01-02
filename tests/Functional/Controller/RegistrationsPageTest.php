<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Membership;
use App\Entity\Registration;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The finance page /registrations/: the date filter and the totals per
 * payment mode and per day, computed by SQL on a text column (amount).
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class RegistrationsPageTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    public function testTheTotalsAddTheCentsPerPaymentModeAndOverThePeriod(): void
    {
        $this->registrations([
            ['2031-01-10', '15.10', Registration::TYPE_CASH],
            ['2031-01-10', '20.20', Registration::TYPE_CASH],
            ['2031-01-10', '12', Registration::TYPE_CHECK],
            ['2031-01-11', '7.5', Registration::TYPE_LOCAL],
        ]);
        $client = $this->aFinanceManagerClient();

        $client->request('GET', '/registrations/', ['from' => '2031-01-01']);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $text = $this->pageText($client);
        $this->assertMatchesRegularExpression('/Total sur toute la période : 54\.8(0)?€/', $text, 'Grand total: 15.10 + 20.20 + 12 + 7.5.');
        // Each payment mode is used on one day only: its total shows once for the period and once for that day.
        $this->assertSame(2, preg_match_all('/(?<![\d.])35\.3(0)?€/', $text), 'The cash total, 15.10 + 20.20, without a float tail.');
        $this->assertSame(2, preg_match_all('/(?<![\d.])12(\.0+)?€/', $text), 'The check total.');
        $this->assertSame(2, preg_match_all('/(?<![\d.])7\.5(0)?€/', $text), 'The local currency total.');
    }

    public function testAnAmountThatIsNotANumberDoesNotBreakThePageAndCountsForNothing(): void
    {
        $this->registrations([
            ['2031-01-10', 'abc', Registration::TYPE_CASH],
            ['2031-01-10', '10', Registration::TYPE_CASH],
        ]);
        $client = $this->aFinanceManagerClient();

        $client->request('GET', '/registrations/', ['from' => '2031-01-01']);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertMatchesRegularExpression('/Total sur toute la période : 10(\.0+)?€/', $this->pageText($client));
    }

    public function testTheFromDateIsTheFirstDayCounted(): void
    {
        $this->registrations([
            ['2031-01-09', '5', Registration::TYPE_CASH],
            ['2031-01-10', '10', Registration::TYPE_CASH],
        ]);
        $client = $this->aFinanceManagerClient();

        $client->request('GET', '/registrations/', ['from' => '2031-01-10']);

        $this->assertMatchesRegularExpression('/Total sur toute la période : 10(\.0+)?€/', $this->pageText($client));
    }

    /**
     * @dataProvider provideWrongDates
     */
    public function testAWrongDateIsReportedAndTheDefaultPeriodIsUsed(string $parameter, string $value): void
    {
        $client = static::aClientWithRoles('ROLE_FINANCE_MANAGER');

        $client->request('GET', '/registrations/', [$parameter => $value]);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, 'la date "' . $value . '"" n\'est pas au bon format (Y-m-d)');
    }

    public function provideWrongDates(): iterable
    {
        yield 'from in french notation' => ['from', '10/01/2031'];

        yield 'from that does not exist' => ['from', '2031-02-30'];

        yield 'from with a time' => ['from', '2031-01-10 10:00'];

        yield 'to that is a word' => ['to', 'tomorrow'];

        yield 'to that does not exist' => ['to', '2031-13-01'];
    }

    // --- helpers ------------------------------------------------------------------------------

    /**
     * The registration of the logged in member would otherwise be entered today, and
     * counted in the totals once today is within the period under test.
     */
    private function aFinanceManagerClient(): KernelBrowser
    {
        $client = static::createClient();
        $user = static::aMemberWithRoles('ROLE_FINANCE_MANAGER');
        $membership = $user->getBeneficiary()->getMembership();
        foreach ($membership->getRegistrations() as $registration) {
            $registration->setCreatedAt(new \DateTime('2030-12-01'));
        }
        static::persist($membership);
        static::logIn($client, $user);

        return $client;
    }

    /**
     * One membership carrying all the registrations.
     *
     * @param array<int, array{string, string, int}> $rows date, amount, mode
     */
    private function registrations(array $rows): Membership
    {
        $membership = MembershipBuilder::aMembership()->registeredOn(...array_map(function (array $row) {
            return new \DateTime($row[0]);
        }, $rows))->build();
        foreach ($membership->getRegistrations() as $index => $registration) {
            $registration->setAmount($rows[$index][1]);
            $registration->setMode($rows[$index][2]);
            // The page lists registrations by the day they were entered.
            $registration->setCreatedAt(new \DateTime($rows[$index][0]));
        }

        return static::persist($membership);
    }

    private function pageText($client): string
    {
        $content = (string) $client->getResponse()->getContent();

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(substr($content, (int) strpos($content, '<body'))), ENT_QUOTES)));
    }
}
