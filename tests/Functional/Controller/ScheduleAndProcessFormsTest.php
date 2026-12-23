<?php

namespace App\Tests\Functional\Controller;

use App\Entity\ClosingException;
use App\Entity\OpeningHour;
use App\Entity\OpeningHourKind;
use App\Entity\ProcessUpdate;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\ShiftScenarios;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The opening hours (a day open from/to, or closed), the exceptional
 * closures and the process updates ("nouveautés") of the back-office.
 *
 * @internal
 */
class ScheduleAndProcessFormsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    // --- opening hours ----------------------------------------------------------------------

    public function testAnOpenDayIsStoredWithItsTimesAndItsKind(): void
    {
        $kind = $this->aKind();
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $this->postHour($client, '/admin/openinghours/new', ['dayOfWeek' => 2, 'start' => '09:30', 'end' => '18:00', 'kind' => $kind->getId()]);

        $hour = static::entityManager()->getRepository(OpeningHour::class)->findOneBy(['dayOfWeek' => 2]);
        $this->assertNotNull($hour, 'The opening hour must be stored: ' . static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertSame('09:30-18:00', $hour->getStart()->format('H:i') . '-' . $hour->getEnd()->format('H:i'));
        $this->assertFalse((bool) $hour->getClosed());
        $this->assertSame($kind->getId(), $hour->getKind()->getId());
        $this->assertTrue($client->getResponse()->isRedirect('/admin/openinghours/'));
        $this->assertSame(["L'horaire a bien été crée !"], static::flashTexts($client, 'success'));
    }

    public function testAClosedDayIsCreatedWithoutTimes(): void
    {
        $kind = $this->aKind();
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $this->postHour($client, '/admin/openinghours/new', ['dayOfWeek' => 6, 'start' => '', 'end' => '', 'closed' => '1', 'kind' => $kind->getId()]);

        $hour = static::entityManager()->getRepository(OpeningHour::class)->findOneBy(['dayOfWeek' => 6]);
        $this->assertNotNull($hour, 'The closed day must be stored: ' . static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertTrue((bool) $hour->getClosed());
        if (null !== $hour->getStart() || null !== $hour->getEnd()) {
            $this->markTestIncomplete('PHP8-B10 open: a closed day created with blank times stores the current time as start and end (edition stores null).');
        }
        $this->assertNull($hour->getStart());
        $this->assertNull($hour->getEnd());
    }

    /**
     * @dataProvider provideTimesThatMakeNoOpeningHour
     */
    public function testAnOpenDayWithBlankOrReversedTimesIsRefused(string $start, string $end): void
    {
        $kind = $this->aKind();
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $this->postHour($client, '/admin/openinghours/new', ['dayOfWeek' => 1, 'start' => $start, 'end' => $end, 'kind' => $kind->getId()]);

        $this->assertSame(0, static::entityManager()->getRepository(OpeningHour::class)->count([]));
        static::assertResponseHas($client, "L'heure de début doit être avant celle de fin");
    }

    public function provideTimesThatMakeNoOpeningHour(): iterable
    {
        yield 'both blank' => ['', ''];

        yield 'end blank' => ['09:00', ''];

        yield 'end before start' => ['18:00', '09:00'];
    }

    public function testAnOpenDayWithTextThatIsNoTimeIsNotStored(): void
    {
        $kind = $this->aKind();
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $this->postHour($client, '/admin/openinghours/new', ['dayOfWeek' => 1, 'start' => '9h30', 'end' => '9h45', 'kind' => $kind->getId()]);

        $this->assertSame(0, static::entityManager()->getRepository(OpeningHour::class)->count([]));
        if ($client->getResponse()->getStatusCode() >= 500) {
            $this->markTestIncomplete('PHP8-B2 open: an opening hour that is not a time ("9h30") ends in a server error instead of a form error.');
        }
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testEditingADayToClosedErasesItsTimesAndReopeningStoresNewOnes(): void
    {
        $hour = $this->anOpeningHour(3, '09:00', '12:00');
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $crawler = $client->request('GET', '/admin/openinghours/edit/' . $hour->getId());
        $this->assertSame('09:00', $crawler->filterXPath('//input[@name="App_opening_hour[start]"]')->attr('value'));

        $this->postHour($client, '/admin/openinghours/edit/' . $hour->getId(), ['dayOfWeek' => 3, 'start' => '09:00', 'end' => '12:00', 'closed' => '1', 'kind' => $hour->getKind()->getId()]);
        $closed = static::reloaded($hour);
        $this->assertTrue((bool) $closed->getClosed());
        $this->assertNull($closed->getStart());
        $this->assertNull($closed->getEnd());
        $this->assertSame(["L'horaire a bien été éditée !"], static::flashTexts($client, 'success'));

        $this->postHour($client, '/admin/openinghours/edit/' . $hour->getId(), ['dayOfWeek' => 3, 'start' => '14:15', 'end' => '19:45', 'kind' => $hour->getKind()->getId()]);
        $reopened = static::reloaded($hour);
        $this->assertFalse((bool) $reopened->getClosed());
        $this->assertSame('14:15-19:45', $reopened->getStart()->format('H:i') . '-' . $reopened->getEnd()->format('H:i'));
    }

    public function testAnOpeningHourIsDeleted(): void
    {
        $hour = $this->anOpeningHour(3, '09:00', '12:00');
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $client->request('DELETE', '/admin/openinghours/' . $hour->getId(), ['form' => ['_token' => static::csrfToken($client, 'form')]]);

        $this->assertSame(0, static::entityManager()->getRepository(OpeningHour::class)->count([]));
        $this->assertSame(["L'horaire a bien été supprimée !"], static::flashTexts($client, 'success'));
    }

    public function testTheOpeningHoursWidgetGeneratorBuildsItsQueryString(): void
    {
        $kind = $this->aKind();
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $client->request('POST', '/admin/openinghours/widget_generator', ['form' => [
            'kind' => $kind->getId(),
            'title' => '1',
            'align' => 'left',
            'generate' => '',
            '_token' => static::csrfToken($client, 'form'),
        ]]);

        static::assertResponseHas($client, 'opening_hour_kind_id=' . $kind->getId() . '&title=1&kind_title=0&align=left');
    }

    // --- closing exceptions --------------------------------------------------------------------

    public function testAClosingExceptionIsStoredWithItsDateAndReason(): void
    {
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $this->postClosing($client, ['date' => '2031-08-15', 'reason' => 'Bank holiday']);

        $closing = static::entityManager()->getRepository(ClosingException::class)->findOneBy([]);
        $this->assertNotNull($closing, 'The closure must be stored: ' . static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertSame('2031-08-15', $closing->getDate()->format('Y-m-d'));
        $this->assertSame('Bank holiday', $closing->getReason());
        $this->assertNotNull($closing->getCreatedBy());
        $this->assertTrue($client->getResponse()->isRedirect('/admin/closingexceptions/'));
        $this->assertSame(['La fermeture exceptionnelle a bien été crée !'], static::flashTexts($client, 'success'));
    }

    public function testTheReasonOfAClosingExceptionIsOptional(): void
    {
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $this->postClosing($client, ['date' => '2031-08-15', 'reason' => '']);

        $closing = static::entityManager()->getRepository(ClosingException::class)->findOneBy([]);
        $this->assertNotNull($closing);
        $this->assertTrue(null === $closing->getReason() || '' === $closing->getReason());
    }

    /**
     * @dataProvider provideDatesThatAreNoDate
     */
    public function testAClosingExceptionWithoutAValidDateIsRefused(string $date): void
    {
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $this->postClosing($client, ['date' => $date, 'reason' => 'x']);

        $this->assertSame(0, static::entityManager()->getRepository(ClosingException::class)->count([]));
        if ('' === trim($date) && $client->getResponse()->getStatusCode() >= 500) {
            $this->markTestIncomplete('PHP8-B8 open: a closure without date crashes on the database instead of a form error.');
        }
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function provideDatesThatAreNoDate(): iterable
    {
        // Spaces get past the "required" of the browser and are trimmed by the form.
        yield 'made of spaces' => ['   '];

        yield 'day and month inverted' => ['15/08/2031'];

        yield 'day that does not exist' => ['2031-02-30'];

        yield 'a word' => ['christmas'];
    }

    public function testTheClosingWidgetListsTheComingClosuresAndNotThePastOnes(): void
    {
        $this->aClosing('+10 days', 'Inventory day');
        $this->aClosing('-10 days', 'Old closure');
        $client = static::createClient();

        $client->request('GET', '/closingexceptions/widget');

        static::assertResponseHas($client, 'Inventory day');
        static::assertResponseLacks($client, 'Old closure');
        static::assertResponseHas($client, 'liste des prochaines fermetures exceptionnelles');

        $client->request('GET', '/closingexceptions/widget', ['title' => '0']);
        static::assertResponseHas($client, 'Inventory day');
        static::assertResponseLacks($client, 'liste des prochaines fermetures exceptionnelles');
    }

    public function testOnlyTheComingClosuresCanBeDeletedFromTheList(): void
    {
        $coming = $this->aClosing('+10 days', 'Coming');
        $past = $this->aClosing('-10 days', 'Past');
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $crawler = $client->request('GET', '/admin/closingexceptions/list');
        static::assertResponseHas($client, 'Past');
        $this->assertSame(['/admin/closingexceptions/' . $coming->getId()], $crawler->filterXPath('//table//form')->extract(['action']), 'Only the coming closure has a delete button.');
        $client->submit($crawler->filterXPath('//table//form')->form());

        $left = static::entityManager()->getRepository(ClosingException::class)->findAll();
        $this->assertCount(1, $left);
        $this->assertSame($past->getId(), $left[0]->getId());
        $this->assertSame(['La fermeture exceptionnelle a bien été supprimée !'], static::flashTexts($client, 'success'));
    }

    // --- process updates ---------------------------------------------------------------------------

    public function testAProcessManagerPublishesAnUpdateDatedNowAndSignedByHim(): void
    {
        $manager = static::aMemberWithRoles('ROLE_PROCESS_MANAGER');
        $client = static::createClient();
        static::logIn($client, $manager);
        $before = new \DateTime('-1 minute');

        static::postForm($client, '/process/updates/new', 'App_process_update', ['title' => 'New fridge rule', 'description' => 'Close the door', 'link' => '']);

        $update = static::entityManager()->getRepository(ProcessUpdate::class)->findOneBy(['title' => 'New fridge rule']);
        $this->assertNotNull($update, 'The update must be stored: ' . static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertGreaterThanOrEqual($before, $update->getDate());
        $this->assertSame($manager->getId(), $update->getAuthor()->getId());
        $this->assertTrue(null === $update->getLink() || '' === $update->getLink());
        $this->assertTrue($client->getResponse()->isRedirect('/process/updates/'));
        $this->assertSame(['Mise à jour de procédure créée'], static::flashTexts($client, 'success'));
    }

    /**
     * @dataProvider provideUpdatesThatAreRefused
     */
    public function testAnUpdateWithoutTitleOrDescriptionIsRefused(array $fields): void
    {
        $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');
        $client->catchExceptions(false);

        try {
            static::postForm($client, '/process/updates/new', 'App_process_update', $fields + ['title' => 'T', 'description' => 'D', 'link' => '']);
        } catch (NotNullConstraintViolationException $e) {
            $this->markTestIncomplete('PHP8-B8 open: an update without title or description crashes on the database instead of a form error (' . strtok($e->getMessage(), "\n") . ').');
        }

        $this->assertSame(0, static::entityManager()->getRepository(ProcessUpdate::class)->count([]));
    }

    public function provideUpdatesThatAreRefused(): iterable
    {
        // Spaces get past the checks of the browser and are trimmed by the form.
        yield 'title made of spaces' => [['title' => '   ']];

        yield 'description made of spaces' => [['description' => '   ']];
    }

    public function testAProcessManagerEditsAnUpdateAndAMemberCannot(): void
    {
        $update = $this->anUpdate('Old title', '-3 days');
        $member = static::createClient();
        static::logIn($member, static::aMemberWithRoles());

        static::postForm($member, '/process/updates/' . $update->getId() . '/edit', 'App_process_update', ['title' => 'Hacked', 'description' => 'D', 'link' => '']);
        $this->assertSame(403, $member->getResponse()->getStatusCode());

        $manager = static::aClientWithRoles('ROLE_PROCESS_MANAGER');
        static::postForm($manager, '/process/updates/' . $update->getId() . '/edit', 'App_process_update', ['title' => 'New title', 'description' => 'D2', 'link' => 'https://example.test/procedure']);

        $edited = static::reloaded($update);
        $this->assertSame('New title', $edited->getTitle());
        $this->assertSame('https://example.test/procedure', $edited->getLink());
        $this->assertSame(['Mise à jour de procédure éditée'], static::flashTexts($manager, 'success'));
    }

    public function testTheUnreadCounterCountsTheUpdatesAfterTheGivenDate(): void
    {
        $this->anUpdate('Recent one', '-1 day');
        $this->anUpdate('Recent two', '-2 days');
        $this->anUpdate('Ancient', '-30 days');
        $client = static::aClientWithRoles();
        $since = (new \DateTime('-10 days'))->format(\DateTimeInterface::W3C);

        $client->request('POST', '/process/updates/count_unread', ['date' => $since], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $answer = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame(2, (int) $answer['count'], 'The count is a number whatever the PHP version (string on 7.4, int on 8.x).');
        $this->assertSame($since, $answer['date']);

        $client->request('POST', '/process/updates/count_unread', ['date' => (new \DateTime('+1 day'))->format(\DateTimeInterface::W3C)], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(0, (int) json_decode($client->getResponse()->getContent(), true)['count']);
    }

    public function testAnUpdateIsDeletedByAProcessManagerOnly(): void
    {
        $update = $this->anUpdate('To delete', '-3 days');
        $member = static::aClientWithRoles();
        $member->request('DELETE', '/process/updates/' . $update->getId(), ['form' => ['_token' => static::csrfToken($member, 'form')]]);
        $this->assertSame(403, $member->getResponse()->getStatusCode());

        $manager = static::aClientWithRoles('ROLE_PROCESS_MANAGER');
        $manager->request('DELETE', '/process/updates/' . $update->getId(), ['form' => ['_token' => static::csrfToken($manager, 'form')]]);

        $this->assertSame(0, static::entityManager()->getRepository(ProcessUpdate::class)->count([]));
    }

    // --- helpers -----------------------------------------------------------------------------------

    private function aKind(): OpeningHourKind
    {
        $kind = new OpeningHourKind();
        $kind->setName('Standard hours');
        $kind->setEnabled(true);

        return static::persist($kind);
    }

    private function anOpeningHour(int $day, string $start, string $end): OpeningHour
    {
        $hour = new OpeningHour();
        $hour->setDayOfWeek($day);
        $hour->setStart(new \DateTime($start));
        $hour->setEnd(new \DateTime($end));
        $hour->setClosed(false);
        $hour->setKind($this->aKind());

        return static::persist($hour);
    }

    private function aClosing(string $when, string $reason): ClosingException
    {
        $closing = new ClosingException();
        $closing->setDate(new \DateTime($when));
        $closing->setReason($reason);

        return static::persist($closing);
    }

    private function anUpdate(string $title, string $when): ProcessUpdate
    {
        $update = new ProcessUpdate();
        $update->setTitle($title);
        $update->setDescription('Description');
        $update->setDate(new \DateTime($when));
        $update->setAuthor(static::persist(static::aMemberWithRoles('ROLE_PROCESS_MANAGER')));

        return static::persist($update);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postHour(KernelBrowser $client, string $url, array $fields): void
    {
        static::postForm($client, $url, 'App_opening_hour', $fields);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postClosing(KernelBrowser $client, array $fields): void
    {
        static::postForm($client, '/admin/closingexceptions/new', 'App_closing_exception', $fields);
    }
}
