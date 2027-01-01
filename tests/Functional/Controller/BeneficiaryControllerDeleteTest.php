<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Membership;
use App\Entity\Note;
use App\Entity\Period;
use App\Entity\PeriodPosition;
use App\Entity\Shift;
use App\Entity\TimeLog;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Deleting a beneficiary (or its whole membership) never deletes a shift: the
 * store's history outlives the people who held the posts. Whoever still holds
 * a post (a shift that has not ended, a fixed post) is not deleted: the post
 * is freed first, the usual way.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class BeneficiaryControllerDeleteTest extends FunctionalTestCase
{
    use ShiftScenarios;

    public function testDeletingABeneficiaryKeepsItsPastShifts(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $userId = $second->getUser()->getId();

        $past = $this->aShiftHeldBy($second, new \DateTime('-10 days 09:00'), true);
        $reserved = ShiftBuilder::aShift()->startingAt(new \DateTime('+5 days 09:00'))->build();
        $reserved->setLastShifter($second);
        static::persist($reserved->getJob(), $reserved);
        $this->aTimeLogFor($past, $membership);

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertSame([], static::flashes($client)['error'] ?? []);
        $em = static::entityManager();
        $em->clear();
        $this->assertNull($em->find(Beneficiary::class, $secondId), 'The beneficiary is deleted.');
        $this->assertNull($em->find(User::class, $userId), 'Its account is deleted.');

        $past = $em->find(Shift::class, $past->getId());
        $this->assertNotNull($past, 'The past shift is still in the history.');
        $this->assertNull($past->getShifter());
        $this->assertNull($past->getBooker());
        $this->assertTrue((bool) $past->getWasCarriedOut(), 'The past shift is still recorded as carried out.');

        $reserved = $em->find(Shift::class, $reserved->getId());
        $this->assertNotNull($reserved, 'The pre-reserved shift is still in the schedule.');
        $this->assertNull($reserved->getLastShifter(), 'The pre-reservation is lifted.');
        $this->assertNull($reserved->getShifter());

        $membership = $em->find(Membership::class, $membership->getId());
        $this->assertCount(1, $membership->getBeneficiaries());
        $this->assertSame(180, $membership->getShiftTimeCount(), 'The time already earned by the household is untouched.');
        $pastLogs = $em->getRepository(TimeLog::class)->findBy(['shift' => $past]);
        $this->assertCount(1, $pastLogs, 'The time log of the past shift still points to it.');

        // The store sees the past shift as a post nobody held.
        $client->request('GET', '/booking/admin/bucket/' . $past->getId() . '/show');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('<i>libre</i>', $client->getResponse()->getContent());
    }

    // --- still holding a post: the deletion is refused ------------------------

    /**
     * @dataProvider startsOfShiftsNotEnded
     */
    public function testABeneficiaryHoldingAShiftThatHasNotEndedIsNotDeleted(string $start): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $shift = $this->aShiftHeldBy($second, new \DateTime($start), false, true);
        $this->aShiftHeldBy($second, new \DateTime('-10 days 09:00'), true);
        $this->aTimeLogFor($shift, $membership);

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertSame(
            ['Second BENEFICIARY est inscrit⋅e à 1 créneau à venir ou en cours : libérez-le avant de supprimer.'],
            static::flashes($client)['error'] ?? []
        );
        $em = static::entityManager();
        $em->clear();
        $this->assertNotNull($em->find(Beneficiary::class, $secondId), 'The beneficiary is still there.');
        $shift = $em->find(Shift::class, $shift->getId());
        $this->assertSame($secondId, $shift->getShifter()->getId(), 'The shift is still theirs.');
        $this->assertTrue($shift->isFixe());
        $this->assertCount(1, $em->getRepository(TimeLog::class)->findBy(['shift' => $shift]), 'Its time log is untouched.');
    }

    /**
     * @return array<string, array{string}>
     */
    public function startsOfShiftsNotEnded(): array
    {
        return [
            'to come' => ['+3 days 09:00'],
            // ShiftBuilder shifts last three hours
            'in progress' => ['-1 hour'],
        ];
    }

    public function testOnceTheShiftIsFreedTheBeneficiaryIsDeleted(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $shift = $this->aShiftHeldBy($second, new \DateTime('+3 days 09:00'));
        $shift->free();
        static::entityManager()->flush();

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame([], static::flashes($client)['error'] ?? []);
        $em = static::entityManager();
        $em->clear();
        $this->assertNull($em->find(Beneficiary::class, $secondId));
        $this->assertNotNull($em->find(Shift::class, $shift->getId()), 'The freed shift is still in the schedule.');
    }

    public function testDeletingABeneficiaryWithoutShiftsStillWorks(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $secondId = $this->secondBeneficiaryOf($membership)->getId();
        static::logIn($client, $this->anAdmin());

        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertNull(static::entityManager()->find(Beneficiary::class, $secondId));
        $this->assertCount(1, static::reloaded($membership)->getBeneficiaries());
    }

    /**
     * The other beneficiary of the household keeps the shift the deleted one
     * had booked for them.
     */
    public function testAShiftBookedForSomeoneElseStaysBooked(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $main = $membership->getMainBeneficiary();
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime('+3 days 09:00'))->bookedBy($main, $second->getUser())->build();
        static::persist($shift->getJob(), $shift);

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertNull(static::entityManager()->find(Beneficiary::class, $secondId));
        $shift = static::reloaded($shift);
        $this->assertSame($main->getId(), $shift->getShifter()->getId());
        $this->assertNull($shift->getBooker());
        $this->assertNotNull($shift->getBookedTime());

        // The planning still opens on a booked shift whose booker is gone.
        $client->request('GET', '/booking/admin/bucket/' . $shift->getId() . '/show');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('quelqu\'un⋅e', $client->getResponse()->getContent());
    }

    /**
     * A member who booked a shift themselves is the author of the time log
     * that credits the household: the log stays, without its author.
     */
    public function testATimeLogCreatedByTheDeletedAccountIsKept(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $past = $this->aShiftHeldBy($second, new \DateTime('-10 days 09:00'), true);
        $log = $this->aTimeLogFor($past, $membership, $second->getUser());

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertNull(static::entityManager()->find(Beneficiary::class, $secondId));
        $log = static::reloaded($log);
        $this->assertNotNull($log);
        $this->assertNull($log->getCreatedBy());
        $this->assertSame(180, static::reloaded($membership)->getShiftTimeCount());
    }

    /**
     * Someone of the team who added a shift to the planning is its creator:
     * the shifts they created stay, without their creator, whether they held
     * them or not.
     */
    public function testTheShiftsCreatedByTheDeletedAccountAreKept(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $held = $this->aShiftHeldBy($second, new \DateTime('-10 days 09:00'), true);
        $free = ShiftBuilder::aShift()->startingAt(new \DateTime('+10 days 09:00'))->build();
        static::persist($free->getJob(), $free);
        foreach ([$held, $free] as $shift) {
            $shift->setCreatedBy($second->getUser());
        }
        static::entityManager()->flush();

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertNull(static::entityManager()->find(Beneficiary::class, $secondId));
        foreach ([$held, $free] as $shift) {
            $shift = static::reloaded($shift);
            $this->assertNotNull($shift);
            $this->assertNull($shift->getCreatedBy());
        }
    }

    /**
     * A past shift kept without its holder looks free, but its time is still
     * counted: booking it again would count it twice.
     */
    public function testAKeptShiftWhoseTimeIsStillCountedCannotBeBookedAgain(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $past = $this->aShiftHeldBy($second, new \DateTime('-10 days 09:00'), true);
        $this->aTimeLogFor($past, $membership);

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $second->getId());
        $this->assertSame([], static::flashes($client)['error'] ?? []);

        $main = static::reloaded($membership)->getMainBeneficiary();
        $form = 'shift_book_forms_' . $past->getId();
        $client->request('POST', sprintf('/shift/%d/book_admin', $past->getId()), [$form => [
            'shifter' => sprintf('#%d %s %s', $main->getMemberNumber(), $main->getFirstname(), $main->getLastname()),
            'fixe' => 0,
            '_token' => static::csrfToken($client, $form),
        ]]);

        $this->assertSame(
            ['Désolé, ce créneau a déjà été réalisé et son temps est compté : il ne peut pas être réservé de nouveau'],
            static::flashes($client)['error'] ?? []
        );
        $this->assertNull(static::reloaded($past)->getShifter());
        $this->assertSame(180, static::reloaded($membership)->getShiftTimeCount(), 'The time of the shift is counted once.');
    }

    public function testABeneficiaryHoldingAFixedPostIsNotDeleted(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $position = $this->aPositionHeldBy($second);

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertSame(
            ['Second BENEFICIARY tient 1 poste fixe : libérez-le avant de supprimer.'],
            static::flashes($client)['error'] ?? []
        );
        $this->assertNotNull(static::entityManager()->find(Beneficiary::class, $secondId), 'The beneficiary is still there.');
        $position = static::reloaded($position);
        $this->assertSame($secondId, $position->getShifter()->getId(), 'The fixed post is still theirs.');
    }

    /**
     * Characterisation, not a wish: the notes written by the deleted account
     * go with it (User::$annotations cascades the removal).
     */
    public function testTheNotesWrittenByTheDeletedAccountAreDeletedWithIt(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $secondId = $second->getId();
        $note = new Note();
        $note->setText('A note about another household.');
        $note->setAuthor($second->getUser());
        $note->setSubject(static::aMembership());
        static::persist($note);
        $noteId = $note->getId();

        static::logIn($client, $this->anAdmin());
        $this->deleteBeneficiary($client, $secondId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $em = static::entityManager();
        $em->clear();
        $this->assertNull($em->find(Beneficiary::class, $secondId));
        $this->assertNull($em->find(Note::class, $noteId));
    }

    /**
     * The shifts belong to the store and stay. The time logs are the lines of
     * the time account of the membership: they are deleted with it.
     */
    public function testDeletingAMembershipKeepsThePastShiftsOfItsBeneficiaries(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $membershipId = $membership->getId();
        $past = $this->aShiftHeldBy($membership->getMainBeneficiary(), new \DateTime('-10 days 09:00'), true);
        $otherPast = $this->aShiftHeldBy($this->secondBeneficiaryOf($membership), new \DateTime('-12 days 09:00'), true);
        $logId = $this->aTimeLogFor($past, $membership)->getId();

        static::logIn($client, $this->aUserWithRoles('ROLE_SUPER_ADMIN'));
        $this->deleteMembership($client, $membershipId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertSame([], static::flashes($client)['error'] ?? []);
        $em = static::entityManager();
        $em->clear();
        $this->assertNull($em->find(Membership::class, $membershipId), 'The membership is deleted.');
        foreach ([$past, $otherPast] as $shift) {
            $shift = $em->find(Shift::class, $shift->getId());
            $this->assertNotNull($shift);
            $this->assertNull($shift->getShifter());
        }
        $this->assertNull($em->find(TimeLog::class, $logId), 'The time log goes with the time account of the membership.');
    }

    /**
     * One beneficiary who still holds a post is enough to keep the whole
     * membership.
     */
    public function testAMembershipWithABeneficiaryHoldingAnUpcomingShiftIsNotDeleted(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $membershipId = $membership->getId();
        $second = $this->secondBeneficiaryOf($membership);
        $upcoming = $this->aShiftHeldBy($second, new \DateTime('+3 days 09:00'));
        $past = $this->aShiftHeldBy($membership->getMainBeneficiary(), new \DateTime('-10 days 09:00'), true);

        static::logIn($client, $this->aUserWithRoles('ROLE_SUPER_ADMIN'));
        $this->deleteMembership($client, $membershipId);

        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertSame(
            ['Second BENEFICIARY est inscrit⋅e à 1 créneau à venir ou en cours : libérez-le avant de supprimer.'],
            static::flashes($client)['error'] ?? []
        );
        $this->assertSame([], static::flashes($client)['success'] ?? []);
        $em = static::entityManager();
        $em->clear();
        $membership = $em->find(Membership::class, $membershipId);
        $this->assertNotNull($membership, 'The membership is still there.');
        $this->assertCount(2, $membership->getBeneficiaries());
        $this->assertSame($second->getId(), $em->find(Shift::class, $upcoming->getId())->getShifter()->getId());
        $this->assertNotNull($em->find(Shift::class, $past->getId())->getShifter(), 'Nothing was detached.');
    }

    // --- helpers -----------------------------------------------------------

    private function deleteBeneficiary(KernelBrowser $client, int $id): void
    {
        // The request must read the database, not the entities this test has just built.
        static::entityManager()->clear();
        $client->request('DELETE', sprintf('/beneficiary/%d', $id), ['form' => ['_token' => static::csrfToken($client, 'form')]]);
    }

    private function deleteMembership(KernelBrowser $client, int $id): void
    {
        static::entityManager()->clear();
        $client->request('DELETE', sprintf('/member/%d', $id), ['form' => ['_token' => static::csrfToken($client, 'form')]]);
    }

    private function aShiftHeldBy(Beneficiary $beneficiary, \DateTime $start, bool $carriedOut = false, bool $fixed = false): Shift
    {
        $shift = ShiftBuilder::aShift()->startingAt($start)->bookedBy($beneficiary)->carriedOut($carriedOut)->fixed($fixed)->build();
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    /**
     * The log that booking a shift writes when the card reader is not used:
     * dated at the start of the shift, for its duration.
     */
    private function aTimeLogFor(Shift $shift, Membership $membership, ?User $author = null): TimeLog
    {
        $log = new TimeLog();
        $log->setMembership($membership);
        $log->setType(TimeLog::TYPE_SHIFT_VALIDATED);
        $log->setShift($shift);
        $log->setTime($shift->getDuration());
        $log->setCreatedAt(clone $shift->getStart());
        $log->setCreatedBy($author);

        return static::persist($log);
    }

    private function aPositionHeldBy(Beneficiary $beneficiary): PeriodPosition
    {
        $job = ShiftBuilder::aShift()->build()->getJob();
        $period = new Period();
        $period->setDayOfWeek(1);
        $period->setStart(new \DateTime('09:00'));
        $period->setEnd(new \DateTime('12:00'));
        $period->setJob($job);
        $position = new PeriodPosition();
        $position->setPeriod($period);
        $position->setWeekCycle('A');
        $position->setShifter($beneficiary);
        $position->setBooker($beneficiary->getUser());
        $position->setBookedTime(new \DateTime());
        static::persist($job, $period, $position);

        return $position;
    }

    private function aMembershipOfTwo(): Membership
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Main', 'Beneficiary')->withAddress())
                ->withBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Second', 'Beneficiary')->withAddress())
                ->build()
        );
    }

    private function secondBeneficiaryOf(Membership $membership): Beneficiary
    {
        return $membership->getBeneficiaries()->filter(function (Beneficiary $b) use ($membership) {
            return $b->getId() !== $membership->getMainBeneficiary()->getId();
        })->first();
    }

    private function anAdmin(): User
    {
        return $this->aUserWithRoles('ROLE_ADMIN');
    }

    private function aUserWithRoles(string ...$roles): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser(UserBuilder::aUser()->withRoles(...$roles)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }
}
