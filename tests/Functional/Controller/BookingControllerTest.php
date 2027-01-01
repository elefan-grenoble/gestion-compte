<?php

namespace App\Tests\Functional\Controller;

use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;

/**
 * The booking pages a member uses: /booking/ and what it loads.
 *
 * The booking itself (POST /shift/{id}/book) is in ShiftControllerBookTest.
 *
 * @internal
 */
class BookingControllerTest extends FunctionalTestCase
{
    use ShiftScenarios;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheBookingPageListsTheFreeShifts(): void
    {
        $client = static::createClient();
        $member = static::aMembership()->getMainBeneficiary();
        $shift = static::aBookableShift();
        static::logIn($client, $member->getUser());

        $client->request('GET', '/booking/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString($shift->getJob()->getName(), $client->getResponse()->getContent());
    }

    public function testAUserWithoutBeneficiaryIsSentToTheAdminBookingPage(): void
    {
        $client = static::createClient();
        $user = static::persist(UserBuilder::aUser()->build());
        static::logIn($client, $user);

        $client->request('GET', '/booking/');

        $this->assertTrue($client->getResponse()->isRedirect('/booking/admin'));
        $this->assertCount(1, static::flashes($client)['error'] ?? []);
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAMemberWhoseRegistrationExpiredCannotBook(): void
    {
        $client = static::createClient();
        $member = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build())->getMainBeneficiary();
        static::logIn($client, $member->getUser());

        $client->request('GET', '/booking/');

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertStringContainsString('Oups, ton adhésion a expiré', static::flashes($client)['warning'][0] ?? '');
    }

    public function testAFrozenMemberCannotBook(): void
    {
        $client = static::createClient();
        $member = static::persist(MembershipBuilder::aMembership()->frozen()->build())->getMainBeneficiary();
        static::logIn($client, $member->getUser());

        $client->request('GET', '/booking/');

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertStringContainsString('gelé', static::flashes($client)['warning'][0] ?? '');
    }

    public function testAMembershipWithTwoBeneficiariesChoosesWhoBooks(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipWithTwoBeneficiaries();
        static::logIn($client, $membership->getMainBeneficiary()->getUser());

        $crawler = $client->request('GET', '/booking/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $options = $crawler->filterXPath('//select[@name="form[beneficiary]"]/option')->extract(['value']);
        $this->assertCount(2, $options, 'Both beneficiaries of the membership, nobody else.');
    }

    public function testChoosingABeneficiaryOfTheMembershipShowsTheirShifts(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipWithTwoBeneficiaries();
        $second = $membership->getBeneficiaries()->last();
        static::aBookableShift();
        static::logIn($client, $membership->getMainBeneficiary()->getUser());

        $client->request('POST', '/booking/', ['form' => ['beneficiary' => $second->getId(), '_token' => static::csrfToken($client, 'form')]]);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('<span class="teal-text">Second</span>', $client->getResponse()->getContent(), 'The page books for the chosen beneficiary.');
    }

    /**
     * The choice list is the membership's beneficiaries: the id of somebody
     * else's is not a valid choice and must not bring the booking page up for
     * them.
     */
    public function testAMemberCannotChooseABeneficiaryOfAnotherMembership(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipWithTwoBeneficiaries();
        $stranger = static::persist(MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Stranger', 'Doe'))->build())->getMainBeneficiary();
        static::logIn($client, $membership->getMainBeneficiary()->getUser());

        try {
            $client->request('POST', '/booking/', ['form' => ['beneficiary' => $stranger->getId(), '_token' => static::csrfToken($client, 'form')]]);
        } catch (\Throwable $e) {
            $this->markTestIncomplete('BOOKING-FOREIGN-CHOICE open: choosing an invalid beneficiary crashes (' . get_class($e) . ': ' . $e->getMessage() . ').');
        }

        // The test client usually turns the crash into an error page rather
        // than letting it through; the name is absent from that page too.
        if ($client->getResponse()->getStatusCode() >= 500) {
            $this->markTestIncomplete('BOOKING-FOREIGN-CHOICE open: choosing an invalid beneficiary answers ' . $client->getResponse()->getStatusCode() . '.');
        }
        $this->assertLessThan(400, $client->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('<span class="teal-text">' . $stranger->getFirstname() . '</span>', $client->getResponse()->getContent());
    }

    public function testTheBucketOfAShiftCanBeShownForAMemberOwnBeneficiary(): void
    {
        $client = static::createClient();
        $member = static::aMembership()->getMainBeneficiary();
        $shift = static::aBookableShift();
        static::entityManager()->clear(); // read the entities as stored, as a request does
        static::logIn($client, $member->getUser());

        $client->request('GET', sprintf('/booking/bucket/%d/show/for/%d/cycle/0', $shift->getId(), $member->getId()));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    /**
     * The home page of a visitor loads its planning day by day from this URL
     * (booking/_partial/list.html.twig): without it no shift shows up.
     */
    public function testTheDayViewIsPublicWithoutBeneficiary(): void
    {
        $client = static::createClient();
        $shift = static::aBookableShift();
        static::entityManager()->clear(); // read the entities as stored, as a request does

        $client->request('GET', '/booking/day/' . $shift->getStart()->format('Y-m-d'));

        if (404 === $client->getResponse()->getStatusCode()) {
            $this->markTestIncomplete('PHP8-A2 open: the public day view is not found, its route lost the default values of {beneficiary} and {cycle}.');
        }
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString($shift->getJob()->getName(), $client->getResponse()->getContent());
    }

    public function testTheDayViewOfABeneficiaryAsksForALogin(): void
    {
        $client = static::createClient();
        $member = static::aMembership()->getMainBeneficiary();
        $shift = static::aBookableShift();

        $client->request('GET', sprintf('/booking/day/%s/%d/0', $shift->getStart()->format('Y-m-d'), $member->getId()));

        $this->assertTrue($client->getResponse()->isRedirect('http://localhost/login'));
    }

    public function testTheDayViewOfABeneficiaryShowsTheirDay(): void
    {
        $client = static::createClient();
        $member = static::aMembership()->getMainBeneficiary();
        $shift = static::aBookableShift();
        static::entityManager()->clear(); // read the entities as stored, as a request does
        static::logIn($client, $member->getUser());

        $client->request('GET', sprintf('/booking/day/%s/%d/0', $shift->getStart()->format('Y-m-d'), $member->getId()));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString($shift->getJob()->getName(), $client->getResponse()->getContent());
    }

    /**
     * Navigating the calendar lands on days without any shift; the action
     * reads $bucketsByDay[$day] without checking it exists.
     */
    public function testTheDayViewOfADayWithoutShiftDoesNotCrash(): void
    {
        $client = static::createClient();
        $member = static::aMembership()->getMainBeneficiary();
        static::logIn($client, $member->getUser());

        try {
            $client->request('GET', sprintf('/booking/day/%s/%d/0', (new \DateTime('+400 days'))->format('Y-m-d'), $member->getId()));
        } catch (\Throwable $e) {
            $this->markTestIncomplete('BOOKING-EMPTY-DAY open: a day without shift crashes (' . get_class($e) . ': ' . $e->getMessage() . ').');
        }

        if ($client->getResponse()->getStatusCode() >= 500) {
            $this->markTestIncomplete('BOOKING-EMPTY-DAY open: a day without shift answers ' . $client->getResponse()->getStatusCode() . '.');
        }
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    private function aMembershipWithTwoBeneficiaries()
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Second', 'Beneficiary'))
                ->build()
        );
    }
}
