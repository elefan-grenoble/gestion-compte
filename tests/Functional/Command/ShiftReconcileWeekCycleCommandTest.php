<?php

namespace App\Tests\Functional\Command;

use App\Entity\Beneficiary;
use App\Entity\Job;
use App\Entity\Period;
use App\Entity\PeriodPosition;
use App\Entity\Shift;
use App\Event\ShiftDeletedEvent;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UniqueSequence;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:shift:reconcile-week-cycle replaces the shifts generated before
 * WEEK_CYCLE_REFERENCE_MONDAY was set, with the week of the cycle of the ISO
 * week number: in 2026-27, the week of Monday 2027-01-04 was generated as A
 * (week 1) while it is B from the reference Monday 2026-12-28 on.
 *
 * @internal
 *
 * @setting CYCLE_TYPE=abcd
 */
class ShiftReconcileWeekCycleCommandTest extends CommandTestCase
{
    private const MONDAY = 0;

    /** @var PeriodPosition */
    private $positionA;

    /** @var PeriodPosition */
    private $positionB;

    /** @var Beneficiary */
    private $fixedA;

    /** @var Beneficiary */
    private $fixedB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withEnv('WEEK_CYCLE_REFERENCE_MONDAY', '2026-12-28');
        $this->withEnv('USE_FLY_AND_FIXED', 'true');
        static::persist(UserBuilder::aUser()->withRoles('ROLE_SUPER_ADMIN')->build());

        $this->fixedA = $this->aBeneficiary();
        $this->fixedB = $this->aBeneficiary();
        $period = new Period();
        $period->setDayOfWeek(self::MONDAY);
        $period->setStart(new \DateTime('09:00'));
        $period->setEnd(new \DateTime('12:00'));
        $period->setJob($this->aJob());
        foreach (['A' => $this->fixedA, 'B' => $this->fixedB] as $weekCycle => $shifter) {
            $position = new PeriodPosition();
            $position->setWeekCycle($weekCycle);
            $position->setShifter($shifter);
            $period->addPosition($position);
        }
        $period = static::persist($period);
        [$this->positionA, $this->positionB] = $period->getPositions()->toArray();
    }

    public function testWithoutForceListsTheShiftsAndChangesNothing(): void
    {
        $this->aShift($this->positionA, '2027-01-04', $this->fixedA, true);
        $this->aShift($this->positionA, '2027-01-04', null);
        $before = $this->shiftsSummary();

        $tester = $this->reconcile(['--date' => '2026-12-13']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('2027-01-04 (semaine B) : 2 créneau(x) de la semaine A à remplacer, dont 1 pris par leur fixe', $tester->getDisplay());
        $this->assertStringContainsString('Simulation', $tester->getDisplay());
        $this->assertSame($before, $this->shiftsSummary());
    }

    public function testReplacesTheShiftsOfTheWrongWeekByTheOnesOfTheRightWeek(): void
    {
        $this->spyOn(ShiftDeletedEvent::NAME);
        $this->aShift($this->positionA, '2026-12-28', $this->fixedA, true);
        $this->aShift($this->positionA, '2027-01-04', $this->fixedA, true);

        $tester = $this->reconcile(['--date' => '2026-12-13', '--force' => true]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([
            '2026-12-28 A fixe ' . $this->fixedA->getId(),
            '2027-01-04 B fixe ' . $this->fixedB->getId(),
        ], $this->shiftsSummary());
        $this->assertCount(1, $this->dispatched(ShiftDeletedEvent::NAME));
        $emails = $this->sentEmails();
        $this->assertCount(1, $emails, 'the fixed shifter of week A is told');
        $this->assertSame($this->fixedA->getEmail(), $emails[0]->getTo()[0]->getAddress());
        $this->assertSame('[ESPACE MEMBRES] Créneau supprimé', $emails[0]->getSubject());
    }

    public function testDoesNotSendTheDeletionEmailWithNoMail(): void
    {
        $this->spyOn(ShiftDeletedEvent::NAME);
        $this->aShift($this->positionA, '2027-01-04', $this->fixedA, true);

        $tester = $this->reconcile(['--date' => '2026-12-13', '--force' => true, '--no-mail' => true]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([
            '2027-01-04 B fixe ' . $this->fixedB->getId(),
        ], $this->shiftsSummary());
        $this->assertSame([], $this->dispatched(ShiftDeletedEvent::NAME));
        $this->assertSame([], $this->sentEmails());
    }

    public function testKeepsTheShiftsAMemberBookedThemselves(): void
    {
        $member = $this->aBeneficiary();
        $booked = $this->aShift($this->positionA, '2027-01-04', $member);

        $tester = $this->reconcile(['--date' => '2026-12-13', '--force' => true]);

        $this->assertStringContainsString('Gardé, à traiter à la main : créneau #' . $booked->getId(), $tester->getDisplay());
        // the day is regenerated all the same: the positions of week B are there
        $this->assertSame([
            '2027-01-04 A ' . $member->getId(),
            '2027-01-04 B fixe ' . $this->fixedB->getId(),
        ], $this->shiftsSummary());
        $this->assertSame([], $this->sentEmails());
    }

    public function testDoesNotTouchTheShiftsBeforeTheGivenDay(): void
    {
        $this->aShift($this->positionA, '2027-01-04', null);
        $this->aShift($this->positionA, '2027-01-11', null);

        $this->reconcile(['--date' => '2027-01-05', '--force' => true]);

        // 2027-01-11 is week C: no position of the period, nothing generated
        $this->assertSame(['2027-01-04 A free'], $this->shiftsSummary());
    }

    public function testDoesNotTouchTheShiftsOfTheRightWeek(): void
    {
        $this->aShift($this->positionB, '2027-01-04', $this->fixedB, true);

        $tester = $this->reconcile(['--date' => '2026-12-13', '--force' => true]);

        $this->assertStringContainsString('0 créneau(x) à remplacer, 0 gardé(s)', $tester->getDisplay());
        $this->assertSame(['2027-01-04 B fixe ' . $this->fixedB->getId()], $this->shiftsSummary());
    }

    public function testRefusesToRunWithoutAReferenceMonday(): void
    {
        $this->withEnv('WEEK_CYCLE_REFERENCE_MONDAY', '');
        $this->aShift($this->positionA, '2027-01-04', null);

        $tester = $this->reconcile(['--force' => true]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('WEEK_CYCLE_REFERENCE_MONDAY', $tester->getDisplay());
        $this->assertSame(['2027-01-04 A free'], $this->shiftsSummary());
    }

    public function testRejectsAMalformedDate(): void
    {
        $tester = $this->reconcile(['--date' => '04/01/2027']);

        $this->assertSame(2, $tester->getStatusCode());
    }

    /**
     * Runs the command on the shifts as stored, like the cron does.
     *
     * @param array<string, mixed> $input
     */
    private function reconcile(array $input): CommandTester
    {
        static::entityManager()->clear();

        return $this->runCommand('app:shift:reconcile-week-cycle', $input);
    }

    /**
     * @return string[] "day week fixe shifter", "day week shifter" or "day week free", by start then id
     */
    private function shiftsSummary(): array
    {
        $em = static::entityManager();
        $em->clear();

        return array_map(static function (Shift $shift) {
            $shifter = $shift->getShifter();

            return $shift->getStart()->format('Y-m-d') . ' ' . $shift->getPosition()->getWeekCycle() . ' '
                . ($shifter ? ($shift->isFixe() ? 'fixe ' : '') . $shifter->getId() : 'free');
        }, $em->getRepository(Shift::class)->findBy([], ['start' => 'ASC', 'id' => 'ASC']));
    }

    private function aShift(PeriodPosition $position, string $day, ?Beneficiary $shifter, bool $fixe = false): Shift
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($day . ' 09:00'))->lasting(180)->forJob($position->getPeriod()->getJob());
        if ($shifter) {
            $shift->bookedBy($shifter);
        }
        $shift = $shift->build();
        $shift->setPosition($position);
        $shift->setFixe($fixe);

        return static::persist($shift);
    }

    private function aBeneficiary(): Beneficiary
    {
        return static::persist(MembershipBuilder::aMembership()->build())->getMainBeneficiary();
    }

    private function aJob(): Job
    {
        $job = new Job();
        $job->setName('job-' . UniqueSequence::next());
        $job->setColor('#cccccc');
        $job->setMinShifterAlert(1);
        $job->setEnabled(true);

        return static::persist($job);
    }
}
