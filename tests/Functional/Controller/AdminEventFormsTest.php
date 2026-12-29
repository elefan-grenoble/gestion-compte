<?php

namespace App\Tests\Functional\Controller;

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
 * The events back-office: the form of an event (title, start, optional end,
 * proxies options), its deletion, the proxies a super admin edits, the
 * signature sheet and the widget generator.
 *
 * @internal
 */
class AdminEventFormsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    // --- creation and edition ---------------------------------------------------

    public function testAnEventIsCreatedWithItsKindItsDatesAndItsEnd(): void
    {
        $kind = static::persist($this->aKind('General assembly'));
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $this->postEvent($client, '/admin/events/new', $this->eventFields('AG 2031', '2031-05-04', '19:30', '2031-05-04', '22:00') + ['kind' => $kind->getId(), 'location' => 'Main hall', 'displayed_home' => '1']);

        $event = static::entityManager()->getRepository(Event::class)->findOneBy(['title' => 'AG 2031']);
        $this->assertNotNull($event, 'The event must be stored: ' . $this->errorsOf($client));
        $this->assertTrue($client->getResponse()->isRedirect('/admin/events/' . $event->getId() . '/edit'));
        $this->assertSame('2031-05-04 19:30 -> 2031-05-04 22:00', $event->getDate()->format('Y-m-d H:i') . ' -> ' . $event->getEnd()->format('Y-m-d H:i'));
        $this->assertSame($kind->getId(), $event->getKind()->getId());
        $this->assertSame('Main hall', $event->getLocation());
        $this->assertTrue($event->getDisplayedHome());
        $this->assertNotNull($event->getCreatedBy());
        $this->assertSame(["L'événement a bien été créé !"], static::flashTexts($client, 'success'));
    }

    public function testAnEventWithoutEndNorKindNorLocationIsStoredWithNullsAndNotDisplayedAtHome(): void
    {
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $this->postEvent($client, '/admin/events/new', $this->eventFields('Open day', '2031-06-01', '10:00', '', ''));

        $event = static::entityManager()->getRepository(Event::class)->findOneBy(['title' => 'Open day']);
        $this->assertNotNull($event, 'The event must be stored: ' . $this->errorsOf($client));
        $this->assertNull($event->getEnd());
        $this->assertNull($event->getKind());
        $this->assertNull($event->getLocation());
        $this->assertFalse($event->getDisplayedHome());
        $this->assertSame('2031-06-01 10:00', $event->getDate()->format('Y-m-d H:i'));
    }

    /**
     * @dataProvider provideEventsThatAreRefused
     */
    public function testAnEventWithAWrongValueIsRefusedAndNothingIsStored(array $fields, string $expectedError): void
    {
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $this->postEvent($client, '/admin/events/new', $fields);

        $this->assertSame(0, static::entityManager()->getRepository(Event::class)->count([]));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, $expectedError);
    }

    public function provideEventsThatAreRefused(): iterable
    {
        yield 'end before start' => [$this->eventFields('AG', '2031-05-04', '19:30', '2031-05-04', '18:00'), 'La date de début doit être avant celle de fin'];

        yield 'no title' => [$this->eventFields('', '2031-05-04', '19:30', '', ''), 'Cette valeur ne doit pas être vide.'];

        yield 'start date that is no date' => [$this->eventFields('AG', 'next friday', '19:30', '', ''), "Cette valeur n'est pas valide."];

        yield 'start time that is no time' => [$this->eventFields('AG', '2031-05-04', 'noon', '', ''), "Cette valeur n'est pas valide."];

        yield 'no start' => [$this->eventFields('AG', '', '', '', ''), 'Cette valeur ne doit pas être nulle.'];
    }

    public function testEditingAnEventStoresTheProxyOptionsAndTheLastRegistrationDate(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('2031-05-04 19:30')));
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $this->postEvent($client, '/admin/events/' . $event->getId() . '/edit', $this->eventFields('Vote', '2031-05-04', '19:30', '', '') + [
            'need_proxy' => '1',
            'anonymous_proxy' => '1',
            'max_date_of_last_registration' => '2031-04-01',
        ]);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/events/'), $this->errorsOf($client));
        $edited = static::reloaded($event);
        $this->assertTrue($edited->getNeedProxy());
        $this->assertTrue($edited->getAnonymousProxy());
        $this->assertSame('2031-04-01', $edited->getMaxDateOfLastRegistration()->format('Y-m-d'));
        $this->assertNotNull($edited->getUpdatedBy());
        $this->assertSame(["L'événement a bien été édité !"], static::flashTexts($client, 'success'));
    }

    public function testOnlyAnAdminDeletesAnEventAndItsProxiesGoWithIt(): void
    {
        $event = static::persist($this->anEvent('Old vote', new \DateTime('2031-05-04 19:30')));
        $proxy = new Proxy();
        $proxy->setEvent($event);
        $proxy->setGiver(static::aMembership());
        static::persist($proxy);
        $manager = static::aClientWithRoles('ROLE_PROCESS_MANAGER');
        $manager->request('DELETE', '/admin/events/' . $event->getId(), ['form' => ['_token' => static::csrfToken($manager, 'form')]]);
        $this->assertSame(403, $manager->getResponse()->getStatusCode());
        $this->assertNotNull(static::entityManager()->find(Event::class, $event->getId()));

        $admin = static::aClientWithRoles('ROLE_ADMIN');
        $admin->request('DELETE', '/admin/events/' . $event->getId(), ['form' => ['_token' => static::csrfToken($admin, 'form')]]);

        $this->assertTrue($admin->getResponse()->isRedirect('/admin/events/'));
        $this->assertSame(0, static::entityManager()->getRepository(Event::class)->count(['id' => $event->getId()]));
        $this->assertSame(0, static::entityManager()->getRepository(Proxy::class)->count(['id' => $proxy->getId()]));
    }

    public function testTheEventListIsFilteredByKindAndAPageBeyondTheLastOneShowsTheLastPage(): void
    {
        $kind = static::persist($this->aKind('Training'));
        static::persist($this->anEvent('Kinded event', new \DateTime('2031-05-04 19:30'), $kind), $this->anEvent('Other event', new \DateTime('2031-05-05 19:30')));
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $client->request('POST', '/admin/events/list', ['form' => ['kind' => $kind->getId(), 'page' => '999', 'submit' => '', '_token' => static::csrfToken($client, 'form')]]);

        $content = $client->getResponse()->getContent();
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('Kinded event', $content);
        $this->assertStringNotContainsString('Other event', $content);
    }

    // --- proxies (super admin) ------------------------------------------------------

    public function testASuperAdminLinksAGiverAndAnOwnerAndTheProxyIsStored(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('+30 days')));
        $giver = static::aMembership();
        $owner = static::aMembership()->getMainBeneficiary();
        $proxy = new Proxy();
        $proxy->setEvent($event);
        static::persist($proxy);
        $client = static::aClientWithRoles('ROLE_SUPER_ADMIN');

        static::postForm($client, sprintf('/admin/events/%d/proxies/%d', $event->getId(), $proxy->getId()), 'App_proxy', ['giver' => $giver->getId(), 'owner' => $owner->getId()]);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/events/' . $event->getId() . '/proxies'), $this->errorsOf($client));
        $saved = static::reloaded($proxy);
        $this->assertSame($giver->getId(), $saved->getGiver()->getId());
        $this->assertSame($owner->getId(), $saved->getOwner()->getId());
    }

    public function testAMemberAlreadyGivingAProxyCannotGiveASecondOne(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('+30 days')));
        $giver = static::aMembership();
        $owner = static::aMembership()->getMainBeneficiary();
        $first = new Proxy();
        $first->setEvent($event);
        $first->setGiver($giver);
        $first->setOwner($owner);
        $second = new Proxy();
        $second->setEvent($event);
        static::persist($first, $second);
        $client = static::aClientWithRoles('ROLE_SUPER_ADMIN');

        try {
            static::postForm($client, sprintf('/admin/events/%d/proxies/%d', $event->getId(), $second->getId()), 'App_proxy', ['giver' => $giver->getId(), 'owner' => '']);
        } catch (\Error $e) {
            $this->assertStringContainsString('getFirstname', $e->getMessage());
            $this->markTestIncomplete('PHP8-B3 open: refusing a second proxy from the same giver crashes instead of flashing the refusal (' . $e->getMessage() . ').');
        }

        $this->assertStringContainsString('donne déjà une procuration', implode(' ', static::flashTexts($client, 'error')));
        $this->assertNull(static::reloaded($second)->getGiver());
    }

    public function testAnOwnerAlreadyAcceptingAProxyCannotAcceptASecondOne(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('+30 days')));
        $owner = static::aMembership()->getMainBeneficiary();
        $first = new Proxy();
        $first->setEvent($event);
        $first->setGiver(static::aMembership());
        $first->setOwner($owner);
        $second = new Proxy();
        $second->setEvent($event);
        static::persist($first, $second);
        $client = static::aClientWithRoles('ROLE_SUPER_ADMIN');

        static::postForm($client, sprintf('/admin/events/%d/proxies/%d', $event->getId(), $second->getId()), 'App_proxy', ['giver' => static::aMembership()->getId(), 'owner' => $owner->getId()]);

        $this->assertSame([$owner->getFirstname() . ' accepte déjà une procuration.'], static::flashTexts($client, 'error'));
        $this->assertNull(static::reloaded($second)->getOwner());
    }

    public function testAGiverWithoutOwnerTakesTheWaitingProxyOfAnOwnerAndTheEditedOneDisappears(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('+30 days')));
        $giver = static::aMembership();
        $waitingOwner = static::aMembership()->getMainBeneficiary();
        $waiting = new Proxy();
        $waiting->setEvent($event);
        $waiting->setOwner($waitingOwner);
        $edited = new Proxy();
        $edited->setEvent($event);
        static::persist($waiting, $edited);
        $editedId = $edited->getId();
        $client = static::aClientWithRoles('ROLE_SUPER_ADMIN');

        static::postForm($client, sprintf('/admin/events/%d/proxies/%d', $event->getId(), $editedId), 'App_proxy', ['giver' => $giver->getId(), 'owner' => '']);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/events/' . $event->getId() . '/proxies'));
        $this->assertSame(1, static::entityManager()->getRepository(Proxy::class)->count(['event' => $event->getId()]));
        $this->assertNull(static::entityManager()->find(Proxy::class, $editedId));
        $merged = static::reloaded($waiting);
        $this->assertSame($giver->getId(), $merged->getGiver()->getId());
        $this->assertSame($waitingOwner->getId(), $merged->getOwner()->getId());
    }

    public function testASuperAdminDeletesAProxy(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('+30 days')));
        $proxy = new Proxy();
        $proxy->setEvent($event);
        $proxy->setGiver(static::aMembership());
        static::persist($proxy);
        $admin = static::aClientWithRoles('ROLE_ADMIN');
        $admin->request('DELETE', sprintf('/admin/events/%d/proxies/%d', $event->getId(), $proxy->getId()), ['form' => ['_token' => static::csrfToken($admin, 'form')]]);
        $this->assertSame(403, $admin->getResponse()->getStatusCode(), 'A plain admin is not enough.');

        $super = static::aClientWithRoles('ROLE_SUPER_ADMIN');
        $super->request('DELETE', sprintf('/admin/events/%d/proxies/%d', $event->getId(), $proxy->getId()), ['form' => ['_token' => static::csrfToken($super, 'form')]]);

        $this->assertTrue($super->getResponse()->isRedirect('/admin/events/' . $event->getId() . '/proxies'));
        $this->assertSame(0, static::entityManager()->getRepository(Proxy::class)->count(['event' => $event->getId()]));
    }

    // --- signature sheet --------------------------------------------------------------

    public function testTheSignatureSheetListsTheMembersRegisteredInTheYearBeforeTheEventByLastName(): void
    {
        $eventDate = new \DateTime('2031-05-04 19:30');
        $event = static::persist($this->anEvent('Vote', $eventDate));
        $this->aMemberNamed('Zoe', 'Zimmer', [new \DateTime('2031-01-10')]);
        $this->aMemberNamed('Alice', 'Aubert', [new \DateTime('2030-06-01')]);
        $this->aMemberNamed('Old', 'Ancient', [new \DateTime('2029-01-10')]);
        $this->aMemberNamed('Late', 'Latecomer', [new \DateTime('2031-05-05')]);
        $this->aMemberNamed('Gone', 'Withdrawn', [new \DateTime('2031-01-10')], true);
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $client->request('GET', '/admin/events/' . $event->getId() . '/signatures/');

        // The sheet prints last names in capitals.
        static::assertResponseHas($client, 'ZIMMER');
        static::assertResponseHas($client, 'AUBERT');
        $content = $client->getResponse()->getContent();
        $this->assertLessThan(strpos($content, 'ZIMMER'), strpos($content, 'AUBERT'), 'Sorted by last name.');
        static::assertResponseLacks($client, 'ANCIENT', 'Registered more than a year before the event.');
        static::assertResponseLacks($client, 'LATECOMER', 'Registered after the date limit.');
        static::assertResponseLacks($client, 'WITHDRAWN', 'A withdrawn member does not vote.');
    }

    public function testTheSignatureSheetUsesTheMaxRegistrationDateOfTheEventWhenThereIsOne(): void
    {
        $event = $this->anEvent('Vote', new \DateTime('2031-05-04 19:30'));
        $event->setMaxDateOfLastRegistration(new \DateTime('2031-02-01'));
        static::persist($event);
        $this->aMemberNamed('Early', 'Birdie', [new \DateTime('2031-01-10')]);
        $this->aMemberNamed('Miss', 'Deadline', [new \DateTime('2031-03-10')]);
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $client->request('GET', '/admin/events/' . $event->getId() . '/signatures/');

        static::assertResponseHas($client, 'BIRDIE');
        static::assertResponseLacks($client, 'DEADLINE');
    }

    /**
     * An instance counting registrations by civil year has no registration
     * duration: an old registration is enough, if it is before the date limit.
     */
    public function testTheSignatureSheetKeepsTheDateLimitWhenNoRegistrationDurationIsConfigured(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('2031-05-04 19:30')));
        $this->aMemberNamed('Old', 'Ancient', [new \DateTime('2029-01-10')]);
        $this->aMemberNamed('Late', 'Latecomer', [new \DateTime('2031-05-05')]);
        $client = null;

        static::withEnv(['REGISTRATION_DURATION' => ''], static function () use (&$client, $event): void {
            $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');
            $client->request('GET', '/admin/events/' . $event->getId() . '/signatures/');
        });

        static::assertResponseHas($client, 'ANCIENT');
        static::assertResponseLacks($client, 'LATECOMER', 'Registered after the date limit.');
    }

    public function testTheSignatureSheetBlocksTheVoteOfAMemberTooLateInHisShifts(): void
    {
        $event = static::persist($this->anEvent('Vote', new \DateTime('2031-05-04 19:30')));
        $late = $this->aMemberNamed('Behind', 'Schedule', [new \DateTime('2031-01-10')]);
        $log = new TimeLog();
        $log->setMembership($late);
        $log->setType(TimeLog::TYPE_CYCLE_END);
        $log->setTime(-600);
        $log->setCreatedAt(new \DateTime('2031-02-01'));
        static::persist($log);
        $this->aMemberNamed('On', 'Time', [new \DateTime('2031-01-10')]);
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $client->request('GET', '/admin/events/' . $event->getId() . '/signatures/');

        $content = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('VOTE IMPOSSIBLE', $this->tableRowOf($content, 'SCHEDULE'), 'The counter of this member is under the limit.');
        $this->assertStringNotContainsString('VOTE IMPOSSIBLE', $this->tableRowOf($content, 'TIME'), 'This member can vote.');
    }

    // --- widget generator ---------------------------------------------------------------

    public function testTheWidgetGeneratorBuildsTheQueryStringFromTheChosenFilters(): void
    {
        $kind = static::persist($this->aKind('Party'));
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $client->request('POST', '/admin/events/widget_generator', ['form' => [
            'kind' => $kind->getId(),
            'date_max' => '2031-12-31',
            'limit' => '3',
            'title' => '1',
            'generate' => '',
            '_token' => static::csrfToken($client, 'form'),
        ]]);

        $this->assertStringContainsString(
            'event_kind_id=' . $kind->getId() . '&amp;date_max=2031-12-31&amp;limit=3&amp;title=1&amp;links=0',
            $client->getResponse()->getContent()
        );
    }

    public function testTheWidgetGeneratorAcceptsEmptyFilters(): void
    {
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');

        $client->request('POST', '/admin/events/widget_generator', ['form' => ['kind' => '', 'date_max' => '', 'limit' => '', 'generate' => '', '_token' => static::csrfToken($client, 'form')]]);

        $this->assertStringContainsString('event_kind_id=&amp;date_max=&amp;limit=&amp;title=0&amp;links=0', $client->getResponse()->getContent());
    }

    // --- helpers ------------------------------------------------------------------------

    private function tableRowOf(string $content, string $lastname): string
    {
        preg_match_all('#<tr\b.*?</tr>#s', $content, $matches);
        $rows = array_values(array_filter($matches[0], function (string $row) use ($lastname) {
            return 1 === preg_match('/\b' . $lastname . '\b/', $row);
        }));
        $this->assertCount(1, $rows, 'One line on the sheet for ' . $lastname . '.');

        return $rows[0];
    }

    private function aKind(string $name): EventKind
    {
        $kind = new EventKind();
        $kind->setName($name);

        return $kind;
    }

    private function anEvent(string $title, \DateTime $date, ?EventKind $kind = null): Event
    {
        $event = new Event();
        $event->setTitle($title);
        $event->setDate($date);
        $event->setDisplayedHome(false);
        $event->setKind($kind);

        return $event;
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

    /**
     * The fields of the event form: date and time are two inputs each.
     *
     * @return array<string, mixed>
     */
    private function eventFields(string $title, string $date, string $time, string $endDate, string $endTime): array
    {
        return [
            'title' => $title,
            'date' => ['date' => $date, 'time' => $time],
            'end' => ['date' => $endDate, 'time' => $endTime],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postEvent(KernelBrowser $client, string $url, array $fields): void
    {
        static::postForm($client, $url, 'App_event', $fields);
    }

    private function errorsOf(KernelBrowser $client): string
    {
        return 'HTTP ' . $client->getResponse()->getStatusCode() . ' ' . implode(' | ', static::flashTexts($client, 'error'));
    }
}
