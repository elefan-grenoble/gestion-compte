<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Event;
use App\Entity\EventKind;
use App\Entity\Membership;
use App\Entity\Proxy;
use App\Entity\TimeLog;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * What members and visitors do with events: the public widget and detail
 * page, giving a proxy (to a chosen member, anonymously), searching the
 * member who will receive it. The "take a proxy" side is in
 * EventProxyTakeTest.
 *
 * Settings of .env.test that matter here: one proxy per member at most,
 * registrations count for one year before the date limit.
 *
 * @internal
 */
class EventMemberFlowsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    // --- public widget and detail ---------------------------------------------------

    public function testTheWidgetListsTheFutureEventsInDateOrderAndNotThePastOnes(): void
    {
        $client = static::createClient();
        static::persist(
            $this->anEvent('Later gathering', '+20 days'),
            $this->anEvent('Sooner gathering', '+5 days'),
            $this->anEvent('Past gathering', '-5 days')
        );

        $client->request('GET', '/events/widget');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, 'Sooner gathering');
        static::assertResponseHas($client, 'Later gathering');
        static::assertResponseLacks($client, 'Past gathering');
        $content = $client->getResponse()->getContent();
        $this->assertLessThan(strpos($content, 'Later gathering'), strpos($content, 'Sooner gathering'));
    }

    public function testTheWidgetKeepsTheOngoingEventsAndShowsTheirEnd(): void
    {
        $client = static::createClient();
        $ongoing = $this->anEvent('Running fair', '-1 hour');
        $ongoing->setEnd(new \DateTime('+2 hours'));
        static::persist($ongoing);

        $client->request('GET', '/events/widget');

        static::assertResponseHas($client, 'Running fair');
        static::assertResponseHas($client, '[en cours]');
    }

    public function testTheWidgetHonoursTheLimitTheLastDayTheKindAndTheDisplayFlags(): void
    {
        $client = static::createClient();
        $kind = static::persist($this->aKind('Workshops'));
        $inTenDays = $this->anEvent('Workshop in ten days', '+10 days');
        $inTenDays->setKind($kind);
        $inTwoDays = $this->anEvent('Workshop in two days', '+2 days');
        $inTwoDays->setKind($kind);
        static::persist($inTenDays, $inTwoDays, $this->anEvent('Unkinded event', '+3 days'));
        $lastDay = (new \DateTime('+10 days'))->format('Y-m-d');

        $client->request('GET', '/events/widget', ['event_kind_id' => $kind->getId(), 'limit' => '1', 'title' => '1', 'links' => '1']);
        static::assertResponseHas($client, 'Workshop in two days');
        static::assertResponseLacks($client, 'Workshop in ten days', 'The limit keeps the first event only.');
        static::assertResponseHas($client, 'liste des prochains événements');
        static::assertResponseHas($client, '/events/' . $inTwoDays->getId());

        $client->request('GET', '/events/widget', ['event_kind_id' => $kind->getId(), 'date_max' => $lastDay, 'title' => '0', 'links' => '0']);
        static::assertResponseHas($client, 'Workshop in ten days');
        static::assertResponseLacks($client, 'liste des prochains événements');
        static::assertResponseLacks($client, '/events/' . $inTwoDays->getId());
        // Without a limit, only the kind filter can leave this one out.
        static::assertResponseLacks($client, 'Unkinded event', 'Only the chosen kind.');

        $client->request('GET', '/events/widget', ['date_max' => (new \DateTime('+1 day'))->format('Y-m-d')]);
        static::assertResponseLacks($client, 'Workshop in two days', 'Events after the last day are left out.');
    }

    public function testTheDetailPageShowsTheDescriptionAsMarkdown(): void
    {
        $event = $this->anEvent('Described event', '+9 days');
        $event->setDescription('A **bold** word');
        $event->setLocation('Town hall');
        static::persist($event);
        $client = static::aClientWithRoles('ROLE_USER');

        $client->request('GET', '/events/' . $event->getId());

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, 'Described event');
        static::assertResponseHas($client, '<strong>bold</strong>');
        static::assertResponseHas($client, 'Town hall');
    }

    // --- giving a proxy ---------------------------------------------------------------

    public function testAMemberGivesAProxyToAChosenMember(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $giver = static::aMembership();
        $owner = static::aMembership()->getMainBeneficiary();
        $client = $this->clientOf($giver);
        $url = sprintf('/events/%d/proxy/give?beneficiary=%d', $event->getId(), $owner->getId());

        $crawler = $client->request('GET', $url);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(0, static::entityManager()->getRepository(Proxy::class)->findBy(['event' => $event]), 'The first page only asks for confirmation.');

        static::postForm($client, $url, 'App_proxy', ['owner' => $owner->getId()]);

        $proxy = static::entityManager()->getRepository(Proxy::class)->findOneBy(['event' => $event]);
        $this->assertNotNull($proxy, 'The proxy must be stored: ' . implode(' | ', static::flashTexts($client, 'error')));
        $this->assertSame($giver->getId(), $proxy->getGiver()->getId());
        $this->assertSame($owner->getId(), $proxy->getOwner()->getId());
        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertStringContainsString('Procuration donnée à', implode(' ', static::flashTexts($client, 'success')));
    }

    public function testAProxyCannotBeGivenToAMemberWhoAlreadyAcceptsTheMaximum(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $owner = static::aMembership()->getMainBeneficiary();
        $this->aProxy($event, static::aMembership(), $owner);
        $client = $this->clientOf(static::aMembership());

        $client->request('GET', sprintf('/events/%d/proxy/give?beneficiary=%d', $event->getId(), $owner->getId()));

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertStringContainsString('accepte déjà de prendre le nombre maximal de procurations (1)', implode(' ', static::flashTexts($client, 'error')));
        $this->assertSame(1, static::entityManager()->getRepository(Proxy::class)->count(['event' => $event]));
    }

    public function testAProxyCannotBeGivenToAMemberWhoGaveHisOwnAlready(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $alreadyGiver = static::aMembership();
        $this->aProxy($event, $alreadyGiver, static::aMembership()->getMainBeneficiary());
        $client = $this->clientOf(static::aMembership());

        $client->request('GET', sprintf('/events/%d/proxy/give?beneficiary=%d', $event->getId(), $alreadyGiver->getMainBeneficiary()->getId()));

        $this->assertStringContainsString('a déjà donné sa procuration', implode(' ', static::flashTexts($client, 'error')));
        $this->assertSame(1, static::entityManager()->getRepository(Proxy::class)->count(['event' => $event]));
    }

    public function testAMemberCannotGiveASecondProxy(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $giver = static::aMembership();
        $this->aProxy($event, $giver, static::aMembership()->getMainBeneficiary());
        $client = $this->clientOf($giver);

        $client->request('GET', '/events/' . $event->getId() . '/proxy/give');

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame(['Oups, tu as déjà donné une procuration'], static::flashTexts($client, 'error'));
    }

    public function testAMemberWhoseRegistrationIsTooOldCannotGiveAProxy(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $expired = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-3 years'))->build());
        $client = $this->clientOf($expired);

        $client->request('GET', '/events/' . $event->getId() . '/proxy/give');

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertStringContainsString('seuls les membres qui ont adhéré ou ré-adhéré après le', implode(' ', static::flashTexts($client, 'error')));
    }

    public function testAMemberGivesAnAnonymousProxyWhichTakesTheWaitingOneOfAnOwner(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $owner = static::aMembership()->getMainBeneficiary();
        $waiting = $this->aProxy($event, null, $owner);
        $giver = static::aMembership();
        $client = $this->clientOf($giver);

        $client->request('POST', '/events/' . $event->getId() . '/proxy/give', ['form' => ['_token' => static::csrfToken($client, 'form')]]);

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame(1, static::entityManager()->getRepository(Proxy::class)->count(['event' => $event]), 'The waiting proxy is completed, not duplicated.');
        $stored = static::reloaded($waiting);
        $this->assertSame($giver->getId(), $stored->getGiver()->getId());
        $this->assertSame($owner->getId(), $stored->getOwner()->getId());
    }

    public function testAMemberGivesAnAnonymousProxyWhenNobodyWaits(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $giver = static::aMembership();
        $client = $this->clientOf($giver);

        $client->request('POST', '/events/' . $event->getId() . '/proxy/give', ['form' => ['_token' => static::csrfToken($client, 'form')]]);

        $proxy = static::entityManager()->getRepository(Proxy::class)->findOneBy(['event' => $event]);
        $this->assertNotNull($proxy);
        $this->assertSame($giver->getId(), $proxy->getGiver()->getId());
        $this->assertNull($proxy->getOwner());
    }

    public function testAMemberRemovesAProxyHeGaveHimselfOnlyIfHeIsItsOwner(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $owner = static::aMembership();
        $proxy = $this->aProxy($event, static::aMembership(), $owner->getMainBeneficiary());

        $stranger = $this->clientOf(static::aMembership());
        $stranger->request('GET', sprintf('/events/%d/proxy/%d/remove', $event->getId(), $proxy->getId()));
        $this->assertSame(1, static::entityManager()->getRepository(Proxy::class)->count(['event' => $event]));

        $holder = $this->clientOf($owner);
        $holder->request('GET', sprintf('/events/%d/proxy/%d/remove', $event->getId(), $proxy->getId()));
        $this->assertSame(0, static::entityManager()->getRepository(Proxy::class)->count(['event' => $event]));
        $this->assertSame(['Ok, bien reçu'], static::flashTexts($holder, 'success'));
    }

    // --- searching who will get the proxy -------------------------------------------------

    public function testTheSearchListsTheMembersOfTheWindowByFirstNameAndLeavesOutTheOthers(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $searcher = static::aMembership();
        $found = $this->aMemberNamed('Quentin', 'Found', [new \DateTime('-2 months')]);
        $this->aMemberNamed('Quentina', 'Expired', [new \DateTime('-3 years')]);
        $this->aMemberNamed('Quentine', 'Gone', [new \DateTime('-2 months')], true);
        $this->aMemberNamed('Someone', 'Else', [new \DateTime('-2 months')]);
        $client = $this->clientOf($searcher);

        $this->postSearch($client, $event, 'Quent');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, 'beneficiary=' . $found->getMainBeneficiary()->getId());
        static::assertResponseHas($client, 'Quentin');
        static::assertResponseLacks($client, 'Quentina', 'Registered too long ago.');
        static::assertResponseLacks($client, 'Quentine', 'Withdrawn members cannot receive a proxy.');
        static::assertResponseLacks($client, 'Someone');
    }

    public function testTheSearchNeverListsTheSearcherHimself(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $searcher = $this->aMemberNamed('Selfie', 'Taker', [new \DateTime('-2 months')]);
        $client = $this->clientOf($searcher);

        $this->postSearch($client, $event, 'Selfie');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseLacks($client, 'beneficiary=' . $searcher->getMainBeneficiary()->getId());
    }

    public function testTheSearchHidesMembersTooLateInTheirShiftsAndSaysSo(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $this->withShiftTime(-600, $this->aMemberNamed('Zaphod', 'Late', [new \DateTime('-2 months')]));
        $this->aMemberNamed('Zaphira', 'Ontime', [new \DateTime('-2 months')]);
        $client = $this->clientOf(static::aMembership());

        $this->postSearch($client, $event, 'Zaph');

        static::assertResponseHas($client, 'Zaphira');
        static::assertResponseLacks($client, 'Zaphod', 'A member 10 hours behind cannot receive a proxy.');
        static::assertResponseHas($client, 'Certains bénéficiaires ne sont pas présents');
    }

    public function testTheLateLimitOfTheSearchMayHaveAFractionOfAnHour(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $this->withShiftTime(-555, $this->aMemberNamed('Ursula', 'Almost', [new \DateTime('-2 months')]));
        $this->withShiftTime(-585, $this->aMemberNamed('Ursuline', 'Late', [new \DateTime('-2 months')]));
        $searcher = static::aMembership();
        $client = null;

        static::withEnv(['TIME_AFTER_WHICH_MEMBERS_ARE_LATE_WITH_SHIFTS' => '-9.5'], function () use (&$client, $searcher, $event): void {
            $client = $this->clientOf($searcher);
            $this->postSearch($client, $event, 'Ursul');
        });

        static::assertResponseHas($client, 'Ursula');
        static::assertResponseLacks($client, 'Ursuline', 'More than 9 hours and a half behind.');
    }

    /**
     * An instance counting registrations by civil year has no registration
     * duration: the search must still work. The window then has no start, but it
     * still ends at the date limit of the event.
     */
    public function testTheSearchWorksWhenNoRegistrationDurationIsConfigured(): void
    {
        $event = static::persist($this->anEvent('Vote', '+30 days'));
        $this->aMemberNamed('Yolanda', 'Civil', [new \DateTime('-3 years')]);
        $this->aMemberNamed('Yolandine', 'Latecomer', [new \DateTime('+31 days')]);
        $searcher = static::aMembership();
        $client = null;

        static::withEnv(['REGISTRATION_DURATION' => ''], function () use (&$client, $searcher, $event): void {
            $client = $this->clientOf($searcher);
            $this->postSearch($client, $event, 'Yoland');
        });

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, 'Yolanda');
        static::assertResponseLacks($client, 'Yolandine', 'Registered after the date limit.');
    }

    /**
     * Same instance, on the page of the event: an old registration does not
     * keep the member from voting.
     */
    public function testTheVoteIsOfferedWhenNoRegistrationDurationIsConfigured(): void
    {
        $event = $this->anEvent('Vote', '+30 days');
        $event->setNeedProxy(true);
        static::persist($event);
        $member = $this->aMemberNamed('Yolanda', 'Civil', [new \DateTime('-3 years')]);
        $client = null;

        static::withEnv(['REGISTRATION_DURATION' => ''], function () use (&$client, $member, $event): void {
            $client = $this->clientOf($member);
            $client->request('GET', '/events/' . $event->getId());
        });

        static::assertResponseHas($client, sprintf('/events/%d/proxy/give', $event->getId()));
    }

    // --- helpers ------------------------------------------------------------------------------

    private function clientOf(Membership $membership): KernelBrowser
    {
        $client = static::createClient();
        static::logIn($client, $membership->getMainBeneficiary()->getUser());

        return $client;
    }

    private function postSearch(KernelBrowser $client, Event $event, string $firstname): void
    {
        static::postForm($client, sprintf('/events/%d/proxy/find_beneficiary', $event->getId()), 'form', ['firstname' => $firstname]);
    }

    private function aKind(string $name): EventKind
    {
        $kind = new EventKind();
        $kind->setName($name);

        return $kind;
    }

    private function anEvent(string $title, string $when): Event
    {
        $event = new Event();
        $event->setTitle($title);
        $event->setDate(new \DateTime($when));
        $event->setDisplayedHome(false);

        return $event;
    }

    private function aProxy(Event $event, ?Membership $giver, ?Beneficiary $owner): Proxy
    {
        $proxy = new Proxy();
        $proxy->setEvent($event);
        $proxy->setGiver($giver);
        $proxy->setOwner($owner);

        return static::persist($proxy);
    }

    private function withShiftTime(int $minutes, Membership $membership): void
    {
        $log = new TimeLog();
        $log->setMembership($membership);
        $log->setType(TimeLog::TYPE_CYCLE_END);
        $log->setTime($minutes);
        static::persist($log);
    }

    /**
     * @param \DateTime[] $registrations
     */
    private function aMemberNamed(string $firstname, string $lastname, array $registrations, bool $withdrawn = false): Membership
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname))
                ->registeredOn(...$registrations)
                ->withdrawn($withdrawn)
                ->build()
        );
    }
}
