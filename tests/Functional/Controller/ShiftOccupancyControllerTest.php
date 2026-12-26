<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Job;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The occupancy page ("créneaux en souffrance"), /booking/shortage: open to
 * every member, numbers only.
 *
 * The data is the week of Monday 2031-03-03, read through "from… to…": the
 * relative periods depend on the day the tests run and are covered by
 * ShiftOccupancyServiceTest.
 *
 * @internal
 */
class ShiftOccupancyControllerTest extends FunctionalTestCase
{
    private const WEEK = '/booking/shortage?period=range&start=2031-03-03&end=2031-03-09';

    /** Nothing else in the application's pages looks like these. */
    private const FIRSTNAME = 'Zéphyrine';
    private const LASTNAME = 'Quetzalcoatl';
    private const USERNAME = 'zquetzalcoatl';

    public function testAnAnonymousVisitorIsSentToTheLoginPage(): void
    {
        $client = static::createClient();

        $client->request('GET', '/booking/shortage');

        $this->assertTrue($client->getResponse()->isRedirect('http://localhost/login'));
    }

    public function testAPlainMemberSeesThePageWithTheNextSevenDaysByDefault(): void
    {
        $client = static::createClient();
        static::logIn($client, static::aMember()->getUser());

        $crawler = $client->request('GET', '/booking/shortage');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame('7 prochains jours', trim($crawler->filterXPath('//*[@id="shortage-period"]')->text()));
        $this->assertCount(1, $crawler->filterXPath('//input[@name="period"][@value="days"][@checked]'));
        $this->assertCount(1, $crawler->filterXPath('//input[@name="show"][@value="incomplete"][@checked]'));
    }

    public function testAUserWithoutBeneficiarySeesThePageToo(): void
    {
        $client = static::createClient();
        static::logIn($client, static::persist(UserBuilder::aUser()->build()));

        $client->request('GET', '/booking/shortage');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testTheTableListsTheSlotsWithAFreePlaceDayByDay(): void
    {
        $client = static::createClient();
        $this->aWeekOfShifts();
        static::logIn($client, static::aMember()->getUser());

        $crawler = $client->request('GET', self::WEEK);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame(['2031-03-03', '2031-03-05'], $crawler->filterXPath('//table[@id="shortage-slots"]/tbody')->extract(['data-day']));
        // Monday: the cash desk has 3 places, 1 held, 1 locked, 1 free; the reception is full.
        $this->assertSame([['9h – 12h', 'occupancy-caisse', '1', '3', '67 %']], self::slotRows($crawler, '2031-03-03'));
        // Wednesday: nobody at the reception.
        $this->assertSame([['14h – 15h30', 'occupancy-accueil', '2', '2', '0 %']], self::slotRows($crawler, '2031-03-05'));
        $this->assertStringContainsString('3 places libres sur 8', self::text($crawler, '//*[@id="shortage-summary"]'));
        $this->assertStringContainsString('63 %', self::text($crawler, '//*[@id="shortage-summary"]'));
    }

    public function testTheFiltersShowTheFullSlotsHideTheFullDaysAndHideAJob(): void
    {
        $client = static::createClient();
        [$reception, $cashDesk] = $this->aWeekOfShifts();
        static::logIn($client, static::aMember()->getUser());

        $crawler = $client->request('GET', self::WEEK . '&show=full');
        $this->assertSame(['2031-03-03', '2031-03-04'], $crawler->filterXPath('//table[@id="shortage-slots"]/tbody')->extract(['data-day']));
        $this->assertSame([['9h – 12h', 'occupancy-accueil', '0', '1', 'complet']], self::slotRows($crawler, '2031-03-03'));

        $crawler = $client->request('GET', self::WEEK . '&show=all');
        $this->assertSame(['2031-03-03', '2031-03-04', '2031-03-05'], $crawler->filterXPath('//table[@id="shortage-slots"]/tbody')->extract(['data-day']));
        $this->assertCount(2, self::slotRows($crawler, '2031-03-03'));

        $crawler = $client->request('GET', self::WEEK . '&show=all&hide_full_days=1');
        $this->assertSame(['2031-03-03', '2031-03-05'], $crawler->filterXPath('//table[@id="shortage-slots"]/tbody')->extract(['data-day']));

        $crawler = $client->request('GET', self::WEEK . '&show=all&hide_jobs[]=' . $cashDesk->getId());
        $this->assertSame(['2031-03-03', '2031-03-05'], $crawler->filterXPath('//table[@id="shortage-slots"]/tbody')->extract(['data-day']));
        $this->assertSame([['9h – 12h', 'occupancy-accueil', '0', '1', 'complet']], self::slotRows($crawler, '2031-03-03'));
        $this->assertCount(1, $crawler->filterXPath(sprintf('//input[@name="hide_jobs[]"][@value="%d"][@checked]', $cashDesk->getId())));
        $this->assertCount(1, $crawler->filterXPath(sprintf('//input[@name="hide_jobs[]"][@value="%d"][not(@checked)]', $reception->getId())));

        $crawler = $client->request('GET', self::WEEK . '&show=full&hide_full_days=1&hide_jobs[]=' . $reception->getId());
        $this->assertCount(0, $crawler->filterXPath('//table[@id="shortage-slots"]'));
        $this->assertCount(1, $crawler->filterXPath('//*[@id="shortage-empty"]'));
    }

    public function testTheStatisticsGiveTheWeeklyRateAndTheDistribution(): void
    {
        $client = static::createClient();
        $this->aWeekOfShifts();
        static::logIn($client, static::aMember()->getUser());

        $crawler = $client->request('GET', self::WEEK);

        $this->assertSame([['03/03/2031', '09/03/2031', '3', '8', '63 %']], self::tableRows($crawler, 'shortage-weeks'));

        // Zéphyrine holds 2 shifts of 3 hours, two other members 3 hours each.
        $this->assertSame([['3h00', '2'], ['6h00', '1']], self::tableRows($crawler, 'shortage-distribution'));
        $summary = self::text($crawler, '//*[@id="shortage-distribution-summary"]');
        $this->assertStringContainsString('3 personnes différentes', $summary);
        $this->assertStringContainsString('4 créneaux réservés', $summary);
        $this->assertStringContainsString('12h00', $summary);
    }

    /**
     * The page is open to every member: whatever the filters, nothing that
     * names a shifter may leave the server, be it in the text or in an
     * attribute.
     *
     * @dataProvider everyDisplay
     */
    public function testThePageNeverNamesAShifter(string $query): void
    {
        $client = static::createClient();
        $this->aWeekOfShifts();
        static::logIn($client, static::aMember()->getUser());

        $client->request('GET', self::WEEK . $query);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        // As served, and with the HTML entities and the JSON escapes (é) decoded.
        $served = $client->getResponse()->getContent();
        $decoded = html_entity_decode($served, ENT_QUOTES | ENT_HTML5);
        $unescaped = preg_replace_callback('/\\\u([0-9a-fA-F]{4})/', static function (array $match): string {
            return mb_convert_encoding(pack('H*', $match[1]), 'UTF-8', 'UTF-16BE');
        }, $decoded);
        $this->assertStringContainsString('occupancy-caisse', $served, 'The page shows the shifts of the week.');
        foreach ([$served, $decoded, $unescaped] as $content) {
            foreach ([self::FIRSTNAME, 'phyrine', self::LASTNAME, self::USERNAME] as $private) {
                $this->assertStringNotContainsStringIgnoringCase($private, $content);
            }
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public function everyDisplay(): array
    {
        return [
            'slots with a free place' => [''],
            'full slots' => ['&show=full'],
            'every slot' => ['&show=all'],
            'every slot, full days hidden' => ['&show=all&hide_full_days=1'],
        ];
    }

    /**
     * @dataProvider invalidPeriods
     */
    public function testAnInvalidPeriodIsExplainedInsteadOfShown(string $query, string $message): void
    {
        $client = static::createClient();
        static::logIn($client, static::aMember()->getUser());

        $crawler = $client->request('GET', '/booking/shortage?' . $query);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString($message, self::text($crawler, '//*[@id="shortage-error"]'));
        $this->assertCount(0, $crawler->filterXPath('//table[@id="shortage-slots"]'));
        $this->assertCount(0, $crawler->filterXPath('//table[@id="shortage-weeks"]'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function invalidPeriods(): array
    {
        return [
            'too long' => ['period=range&start=2031-03-01&end=2031-04-01', 'ne peut pas dépasser 31 jours'],
            'backwards' => ['period=range&start=2031-03-09&end=2031-03-03', 'précède'],
            'not a date' => ['period=range&start=2031-02-30&end=tomorrow', 'premier et le dernier jour'],
            'too many days' => ['period=days&days=400', 'entre 1 et 31'],
            'half a day' => ['period=days&days=1.5', 'entre 1 et 31'],
            'not a number of days' => ['period=days&days=abc', 'entre 1 et 31'],
            'no number of days' => ['period=days&days=', 'entre 1 et 31'],
            'unknown' => ['period=year', 'Période inconnue'],
            'not a string' => ['period[]=days', 'Période inconnue'],
        ];
    }

    public function testAPeriodWithoutShiftSaysSo(): void
    {
        $client = static::createClient();
        static::logIn($client, static::aMember()->getUser());

        $crawler = $client->request('GET', '/booking/shortage?period=range&start=2032-03-03&end=2032-03-03');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('aucun créneau', self::text($crawler, '//*[@id="shortage-summary"]'));
        $this->assertCount(1, $crawler->filterXPath('//*[@id="shortage-empty"]'));
        $this->assertCount(1, $crawler->filterXPath('//*[@id="shortage-nobody"]'));
        $this->assertCount(0, $crawler->filterXPath('//table[@id="shortage-distribution"]'));
    }

    public function testTheHomePageLinksToThePage(): void
    {
        $client = static::createClient();
        static::logIn($client, static::aMember()->getUser());

        $crawler = $client->request('GET', '/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/booking/shortage"]'));
    }

    public function testTheHomePageLinksToThePageForAUserWithoutBeneficiaryToo(): void
    {
        $client = static::createClient();
        static::logIn($client, static::persist(UserBuilder::aUser()->build()));

        $crawler = $client->request('GET', '/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/booking/shortage"]'));
    }

    /**
     * The bounds of the number of days are checked by the server, for the
     * "days" period only: a native constraint on the field would hold back
     * the whole form, whatever the period chosen.
     */
    public function testANumberOfDaysOutOfBoundsDoesNotHoldBackAnotherPeriod(): void
    {
        $client = static::createClient();
        static::logIn($client, static::aMember()->getUser());

        foreach (['period=day&days=32', 'period=day&days=1.5', 'period=next_week&days=1.5', 'period=day&days=abc'] as $query) {
            $crawler = $client->request('GET', '/booking/shortage?' . $query);

            $this->assertSame(200, $client->getResponse()->getStatusCode(), $query);
            $this->assertCount(0, $crawler->filterXPath('//*[@id="shortage-error"]'), $query);
            $this->assertCount(1, $crawler->filterXPath('//*[@id="shortage-period"]'), $query);
        }

        $this->assertCount(1, $crawler->filterXPath('//form[@id="shortage-form"][@novalidate]'));
        $this->assertCount(0, $crawler->filterXPath('//input[@name="days"][@min or @max]'));
    }

    /**
     * The week of 2031-03-03.
     *
     * Monday 9h-12h: reception 1 place, held; cash desk 3 places, 1 held by
     * Zéphyrine, 1 locked, 1 free. Tuesday 9h-12h: cash desk 2 places, held
     * (one by Zéphyrine). Wednesday 14h-15h30: reception 2 places, free.
     * 8 places, 3 free, 1 locked: 5 out of 8 are not free, 63 %.
     *
     * @return array{Job, Job} the reception and the cash desk
     */
    private function aWeekOfShifts(): array
    {
        $reception = static::persist(self::aJob('occupancy-accueil'));
        $cashDesk = static::persist(self::aJob('occupancy-caisse'));
        $zephyrine = static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(
                    BeneficiaryBuilder::aBeneficiary()
                        ->named(self::FIRSTNAME, self::LASTNAME)
                        ->withUser(UserBuilder::aUser()->withUsername(self::USERNAME)->withEmail(self::USERNAME . '@example.org'))
                )
                ->build()
        )->getMainBeneficiary();
        $second = static::aMember();
        $third = static::aMember();

        static::persist(
            self::aShift('2031-03-03 09:00', $reception)->bookedBy($second)->build(),
            self::aShift('2031-03-03 09:00', $cashDesk)->bookedBy($zephyrine)->build(),
            self::aShift('2031-03-03 09:00', $cashDesk)->locked()->build(),
            self::aShift('2031-03-03 09:00', $cashDesk)->build(),
            self::aShift('2031-03-04 09:00', $cashDesk)->bookedBy($zephyrine)->build(),
            self::aShift('2031-03-04 09:00', $cashDesk)->bookedBy($third)->build(),
            self::aShift('2031-03-05 14:00', $reception)->lasting(90)->build(),
            self::aShift('2031-03-05 14:00', $reception)->lasting(90)->build()
        );

        return [$reception, $cashDesk];
    }

    private static function aMember(): Beneficiary
    {
        return static::persist(MembershipBuilder::aMembership()->build())->getMainBeneficiary();
    }

    private static function aJob(string $name): Job
    {
        $job = new Job();
        $job->setName($name);
        $job->setColor('#cccccc');
        $job->setMinShifterAlert(2);
        $job->setEnabled(true);

        return $job;
    }

    private static function aShift(string $start, Job $job): ShiftBuilder
    {
        return ShiftBuilder::aShift()->startingAt(new \DateTime($start))->forJob($job);
    }

    /**
     * The cells of the slots of a day: time, job, free places, places, rate.
     *
     * @return list<list<string>>
     */
    private static function slotRows(Crawler $crawler, string $day): array
    {
        return self::rows($crawler->filterXPath(sprintf('//table[@id="shortage-slots"]/tbody[@data-day="%s"]/tr[@data-job]', $day)));
    }

    /**
     * @return list<list<string>>
     */
    private static function tableRows(Crawler $crawler, string $id): array
    {
        return self::rows($crawler->filterXPath(sprintf('//table[@id="%s"]/tbody/tr', $id)));
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $rows): array
    {
        return $rows->each(static function (Crawler $row): array {
            return $row->filterXPath('.//td')->each(static function (Crawler $cell): string {
                return self::normalized($cell->text());
            });
        });
    }

    private static function text(Crawler $crawler, string $xpath): string
    {
        return self::normalized($crawler->filterXPath($xpath)->text());
    }

    private static function normalized(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $text)));
    }
}
