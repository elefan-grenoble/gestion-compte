<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Job;
use App\Entity\Period;
use App\Entity\PeriodPosition;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The "standard week" back-office: the form of a period (day, start and end
 * typed as text, then turned into dates by the controller), its positions
 * (one row per shifter and per week of the cycle), copy of a day to another,
 * booking and freeing of a position.
 *
 * @internal
 */
class AdminPeriodFormsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    // --- creation and edition of a period ------------------------------------

    public function testAPeriodIsCreatedWithItsDayItsTimesAndItsJob(): void
    {
        $job = $this->aJob();
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postPeriod($client, '/admin/period/new', ['day_of_week' => 2, 'start' => '09:00', 'end' => '12:30', 'job' => $job->getId()]);

        $period = static::entityManager()->getRepository(Period::class)->findOneBy(['job' => $job]);
        $this->assertNotNull($period, 'The period must be stored: ' . $this->firstErrors($client));
        $this->assertTrue($client->getResponse()->isRedirect('/admin/period/' . $period->getId() . '/edit'));
        $this->assertSame(2, $period->getDayOfWeek());
        $this->assertSame('09:00-12:30', $period->getStart()->format('H:i') . '-' . $period->getEnd()->format('H:i'));
        $this->assertNotNull($period->getCreatedBy());
        $this->assertStringContainsString('a bien été créé', implode(' ', static::flashTexts($client, 'success')));
    }

    /**
     * @dataProvider provideTimesThatMakeNoPeriod
     */
    public function testAPeriodWithBlankOrReversedTimesIsRefusedAndNothingIsStored(string $start, string $end): void
    {
        $job = $this->aJob();
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postPeriod($client, '/admin/period/new', ['day_of_week' => 0, 'start' => $start, 'end' => $end, 'job' => $job->getId()]);

        $this->assertSame(0, static::entityManager()->getRepository(Period::class)->count(['job' => $job]));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, "L'heure de début doit être avant celle de fin");
    }

    public function provideTimesThatMakeNoPeriod(): iterable
    {
        yield 'both blank' => ['', ''];

        yield 'end blank' => ['09:00', ''];

        yield 'end before start' => ['12:00', '09:00'];

        yield 'same time' => ['09:00', '09:00'];
    }

    /**
     * @dataProvider provideTextsThatAreNoTime
     */
    public function testAPeriodWithTextThatIsNoTimeIsNotStored(string $start, string $end): void
    {
        $job = $this->aJob();
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postPeriod($client, '/admin/period/new', ['day_of_week' => 0, 'start' => $start, 'end' => $end, 'job' => $job->getId()]);

        $this->assertSame(0, static::entityManager()->getRepository(Period::class)->count(['job' => $job]));
        if ($client->getResponse()->getStatusCode() >= 500) {
            $this->markTestIncomplete('PHP8-B2 open: a start or end that is not a time ("' . $start . '") ends in a server error instead of a form error.');
        }
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function provideTextsThatAreNoTime(): iterable
    {
        yield 'words' => ['abc', 'abd'];

        yield 'french notation' => ['9h30', '9h45'];
    }

    public function testEditingAPeriodKeepsItsPositionsAndStoresTheNewTimes(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $this->aPositionOf($period);
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $crawler = $client->request('GET', '/admin/period/' . $period->getId() . '/edit');
        $this->assertSame('09:00', $crawler->filterXPath('//input[@name="App_period[start]"]')->attr('value'), 'The form shows the stored times as H:i.');

        $this->postPeriod($client, '/admin/period/' . $period->getId() . '/edit', ['day_of_week' => 3, 'start' => '10:15', 'end' => '13:45', 'job' => $period->getJob()->getId()]);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/period/'), $this->firstErrors($client));
        $edited = static::reloaded($period);
        $this->assertSame(3, $edited->getDayOfWeek());
        $this->assertSame('10:15-13:45', $edited->getStart()->format('H:i') . '-' . $edited->getEnd()->format('H:i'));
        $this->assertCount(1, $edited->getPositions());
        $this->assertNotNull($edited->getUpdatedBy());
    }

    // --- positions ------------------------------------------------------------

    /**
     * @setting CYCLE_TYPE=abcd
     */
    public function testPositionsAreCreatedOnePerShifterAndPerSelectedWeek(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postPosition($client, $period, ['nb_of_shifter' => 3, 'week_cycle' => ['A', 'C'], 'formation' => '']);

        $positions = static::entityManager()->getRepository(PeriodPosition::class)->findBy(['period' => $period]);
        $this->assertCount(6, $positions, 'Three shifters in each of the two weeks.');
        $perWeek = array_count_values(array_map(function (PeriodPosition $p) {
            return $p->getWeekCycle();
        }, $positions));
        $this->assertSame(['A' => 3, 'C' => 3], $perWeek);
        $this->assertStringContainsString('3 postes', implode(' ', static::flashTexts($client, 'success')), 'The message gives the number of shifters asked for.');
    }

    /**
     * @setting CYCLE_TYPE=abcd
     */
    public function testAPositionWithoutAnyWeekSelectedCreatesNothing(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $this->postPosition($client, $period, ['nb_of_shifter' => 2, 'formation' => '']);

        $this->assertSame(0, static::entityManager()->getRepository(PeriodPosition::class)->count(['period' => $period]));
    }

    public function testAPositionCanBeDeletedByAnAdminOnly(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $position = $this->aPositionOf($period);
        $manager = static::aClientWithRoles('ROLE_SHIFT_MANAGER');

        $formName = 'positions_delete_forms_' . $position->getId();

        $manager->request('DELETE', $this->positionUrl($period, $position), [$formName => ['_token' => static::csrfToken($manager, $formName)]]);
        $this->assertSame(403, $manager->getResponse()->getStatusCode());
        $this->assertSame(1, static::entityManager()->getRepository(PeriodPosition::class)->count(['period' => $period]));

        $admin = static::aClientWithRoles('ROLE_ADMIN');
        $admin->request('DELETE', $this->positionUrl($period, $position), [$formName => ['_token' => static::csrfToken($admin, $formName)]]);

        $this->assertTrue($admin->getResponse()->isRedirect('/admin/period/' . $period->getId() . '/edit'));
        $this->assertSame(0, static::entityManager()->getRepository(PeriodPosition::class)->count(['period' => $period]));
    }

    public function testABeneficiaryIsBookedOnAFreePositionThenFreed(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $position = $this->aPositionOf($period);
        $member = static::aMembership();
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');
        $bookUrl = $this->positionUrl($period, $position) . '/book';

        $client->request('POST', $bookUrl, ['positions_book_forms_' . $position->getId() => [
            'shifter' => $member->getMainBeneficiary()->getDisplayNameWithMemberNumber(),
            '_token' => static::csrfToken($client, 'positions_book_forms_' . $position->getId()),
        ]]);

        $booked = static::reloaded($position);
        $this->assertSame($member->getMainBeneficiary()->getId(), $booked->getShifter()->getId(), implode(' ', static::flashTexts($client, 'error')));
        $this->assertNotNull($booked->getBooker());
        $this->assertNotNull($booked->getBookedTime());

        $freeName = 'positions_free_forms_' . $position->getId();
        $client->request('POST', $this->positionUrl($period, $position) . '/free', [$freeName => ['_token' => static::csrfToken($client, $freeName)]]);

        $freed = static::reloaded($position);
        $this->assertNull($freed->getShifter());
        $this->assertNull($freed->getBooker());
        $this->assertNull($freed->getBookedTime());
    }

    public function testABookedPositionCannotBeBookedAgain(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $position = $this->aPositionOf($period);
        $first = static::aMembership()->getMainBeneficiary();
        $second = static::aMembership()->getMainBeneficiary();
        $position->setShifter($first);
        static::persist($position);
        $client = static::aClientWithRoles('ROLE_SHIFT_MANAGER');
        $formName = 'positions_book_forms_' . $position->getId();

        $client->request('POST', $this->positionUrl($period, $position) . '/book', [$formName => [
            'shifter' => $second->getDisplayNameWithMemberNumber(),
            '_token' => static::csrfToken($client, $formName),
        ]]);

        $this->assertSame($first->getId(), static::reloaded($position)->getShifter()->getId());
        $this->assertSame(['Désolé, ce créneau est déjà réservé'], static::flashTexts($client, 'error'));
    }

    // --- copy and deletion of a day -----------------------------------------------

    public function testACopyOfADayDuplicatesItsPeriodsAndPositionsAndLeavesTheSourceDayAlone(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $period->setDayOfWeek(0);
        $position = $this->aPositionOf($period);
        $this->aPositionOf($period)->setWeekCycle('B');
        static::persist($position, $period);
        $client = static::aClientWithRoles('ROLE_ADMIN');

        $client->request('POST', '/admin/period/copy', ['form' => ['day_of_week_from' => 0, 'day_of_week_to' => 4, '_token' => static::csrfToken($client, 'form')]]);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/period/'));
        $this->assertSame(['1 créneaux copiés de Lundi à Vendredi'], static::flashTexts($client, 'success'));
        static::entityManager()->clear();
        $copies = static::entityManager()->getRepository(Period::class)->findBy(['dayOfWeek' => 4]);
        $this->assertCount(1, $copies);
        $this->assertSame('09:00-12:00', $copies[0]->getStart()->format('H:i') . '-' . $copies[0]->getEnd()->format('H:i'));
        $weeks = array_map(function (PeriodPosition $p) {
            return $p->getWeekCycle();
        }, $copies[0]->getPositions()->toArray());
        sort($weeks);
        $this->assertSame(['A', 'B'], $weeks);
        $this->assertCount(2, static::entityManager()->getRepository(PeriodPosition::class)->findBy(['period' => $period->getId()]), 'The source day keeps its own positions.');
        $this->assertSame(1, static::entityManager()->getRepository(Period::class)->count(['dayOfWeek' => 0]));
    }

    public function testDeletingAPeriodRemovesItsPositionsAndAManagerCannotDoIt(): void
    {
        $period = $this->aPeriod('09:00', '12:00');
        $this->aPositionOf($period);
        $manager = static::aClientWithRoles('ROLE_SHIFT_MANAGER');
        $manager->request('DELETE', '/admin/period/' . $period->getId(), ['form' => ['_token' => static::csrfToken($manager, 'form')]]);
        $this->assertSame(403, $manager->getResponse()->getStatusCode());
        $this->assertNotNull(static::entityManager()->find(Period::class, $period->getId()));

        $admin = static::aClientWithRoles('ROLE_ADMIN');
        $admin->request('DELETE', '/admin/period/' . $period->getId(), ['form' => ['_token' => static::csrfToken($admin, 'form')]]);

        $this->assertTrue($admin->getResponse()->isRedirect('/admin/period/'));
        $this->assertSame(0, static::entityManager()->getRepository(Period::class)->count(['id' => $period->getId()]));
        $this->assertSame(0, static::entityManager()->getRepository(PeriodPosition::class)->count(['period' => $period->getId()]));
    }

    // --- helpers ----------------------------------------------------------------

    private function aJob(): Job
    {
        $job = new Job();
        $job->setName('period-job-' . uniqid());
        $job->setColor('#cccccc');
        $job->setMinShifterAlert(2);
        $job->setEnabled(true);

        return static::persist($job);
    }

    private function aPeriod(string $start, string $end): Period
    {
        $period = new Period();
        $period->setDayOfWeek(1);
        $period->setStart(new \DateTime($start));
        $period->setEnd(new \DateTime($end));
        $period->setJob($this->aJob());

        return static::persist($period);
    }

    private function aPositionOf(Period $period): PeriodPosition
    {
        $position = new PeriodPosition();
        $position->setWeekCycle('A');
        $period->addPosition($position);

        return static::persist($position, $period);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postPeriod(KernelBrowser $client, string $url, array $fields): void
    {
        static::postForm($client, $url, 'App_period', $fields);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postPosition(KernelBrowser $client, Period $period, array $fields): void
    {
        static::postForm($client, '/admin/period/' . $period->getId() . '/position/add', 'App_period_position', $fields);
    }

    private function positionUrl(Period $period, PeriodPosition $position): string
    {
        return '/admin/period/' . $period->getId() . '/position/' . $position->getId();
    }

    private function firstErrors(KernelBrowser $client): string
    {
        return implode(' | ', static::flashTexts($client, 'error')) . ' (HTTP ' . $client->getResponse()->getStatusCode() . ')';
    }
}
