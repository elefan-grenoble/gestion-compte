<?php

namespace App\Tests\Functional\Command;

use App\Entity\Address;
use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\HelloassoPayment;
use App\Entity\Job;
use App\Entity\Membership;
use App\Entity\Period;
use App\Entity\PeriodPosition;
use App\Entity\Shift;
use App\Entity\ShiftFreeLog;
use App\Entity\TimeLog;
use App\Event\HelloassoEvent;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;

/**
 * The commands that are run once, by hand, to repair or initialise data:
 * what they write has to be right the first time, nobody reviews it.
 *
 * @internal
 */
class OneOffCommandsTest extends CommandTestCase
{
    // ---------------------------------------------------------------- app:user:fix_beneficiary_addresses

    public function testABeneficiaryWithoutAddressGetsACopyOfTheAddressOfTheMainBeneficiary(): void
    {
        $membership = MembershipBuilder::aMembership()
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress())
            ->withBeneficiary(BeneficiaryBuilder::aBeneficiary())
            ->build()
        ;
        $noAddressAtAll = MembershipBuilder::aMembership()
            ->withBeneficiary(BeneficiaryBuilder::aBeneficiary())
            ->build()
        ;
        static::persist($membership, $noAddressAtAll);
        $main = $membership->getMainBeneficiary();
        $second = $this->secondBeneficiary($membership);
        $ids = [$main->getId(), $second->getId(), $this->secondBeneficiary($noAddressAtAll)->getId()];

        $tester = $this->runCommand('app:user:fix_beneficiary_addresses');

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Updating address for beneficiary ' . $second->getId(), $tester->getDisplay());
        $em = static::entityManager();
        $em->clear();
        [$main, $second, $stillWithout] = array_map(static function ($id) use ($em) {
            return $em->find(Beneficiary::class, $id);
        }, $ids);
        $this->assertSame('Grenoble', $second->getAddress()->getCity());
        $this->assertSame('1 rue du Test', $second->getAddress()->getStreet1());
        $this->assertSame('38000', (string) $second->getAddress()->getZipcode());
        $this->assertNotSame($main->getAddress()->getId(), $second->getAddress()->getId(), 'a copy, not the same address');
        $this->assertNull($stillWithout->getAddress(), 'nothing to copy from');
        $this->assertCount(2, $em->getRepository(Address::class)->findAll());
    }

    // ---------------------------------------------------------------- app:shiftfreelog:init_shift_string_field

    public function testTheShiftStringOfAFreeLogIsFilledFromItsShiftButNeverOverwritten(): void
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime('2030-03-06 09:30'))->lasting(150)->build();
        $shift->getJob()->setName('Caisse');
        static::persist($shift->getJob(), $shift);
        $empty = $this->aFreeLog($shift, '');
        $kept = $this->aFreeLog($shift, 'written by hand');
        $noShift = $this->aFreeLog(null, '');

        $tester = $this->runCommand('app:shiftfreelog:init_shift_string_field');

        $this->assertStringContainsString('1 logs mis à jour', $tester->getDisplay());
        $em = static::entityManager();
        $em->clear();
        $string = static function ($log) use ($em) {
            return $em->find(ShiftFreeLog::class, $log->getId())->getShiftString();
        };
        $this->assertSame('Caisse - 06/03/2030 - 9h30 à 12h00', $string($empty));
        $this->assertSame('written by hand', $string($kept));
        $this->assertSame('', $string($noShift));
    }

    // ---------------------------------------------------------------- app:user:init_first_shift_date

    public function testTheFirstShiftDateIsTheDayOfTheEarliestShiftOfMembersWhoHaveNone(): void
    {
        $first = MembershipBuilder::aMembership()->build();
        $alreadyInitialised = MembershipBuilder::aMembership()->withFirstShiftDate(new \DateTime('2019-01-01'))->build();
        $neverShifted = MembershipBuilder::aMembership()->build();
        static::persist($first, $alreadyInitialised, $neverShifted);
        $this->aShiftOf($first, '2030-03-12 14:00');
        $this->aShiftOf($first, '2030-03-05 09:00');
        $this->aShiftOf($alreadyInitialised, '2030-03-05 09:00');

        $tester = $this->runCommand('app:user:init_first_shift_date');

        $this->assertStringContainsString('1 membre mis à jour', $tester->getDisplay());
        $em = static::entityManager();
        $em->clear();
        $date = static function (Membership $membership) use ($em) {
            $date = $em->find(Membership::class, $membership->getId())->getFirstShiftDate();

            return $date ? $date->format('Y-m-d H:i') : null;
        };
        $this->assertSame('2030-03-05 00:00', $date($first));
        $this->assertSame('2019-01-01 00:00', $date($alreadyInitialised));
        $this->assertNull($date($neverShifted));
    }

    // ---------------------------------------------------------------- app:user:init_time_log / fix_time_log

    public function testInitTimeLogCreatesTheLogsOfTheRecentShiftsAndTheStartOfTheCycle(): void
    {
        $oldMember = MembershipBuilder::aMembership()->withFirstShiftDate(new \DateTime('2020-01-06'))->build();
        $newMember = MembershipBuilder::aMembership()->withFirstShiftDate(new \DateTime('-5 days'))->build();
        $neverShifted = MembershipBuilder::aMembership()->build();
        static::persist($oldMember, $newMember, $neverShifted);
        $this->aShiftOf($oldMember, '-3 days 09:00');
        $this->aShiftOf($oldMember, '-100 days 09:00'); // far before the previous cycle
        $this->aShiftOf($newMember, '-3 days 14:00');

        $tester = $this->runCommand('app:user:init_time_log');

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('2 logs de créneaux réalisés créés', $tester->getDisplay());
        $this->assertStringContainsString('1 logs de début de cycle créés', $tester->getDisplay());
        $this->assertSame(180, $this->shiftMinutesOf($oldMember), 'one shift of 3 hours, the one 100 days ago is out of the window');
        $this->assertSame(180, $this->shiftMinutesOf($newMember));
        $this->assertSame(2, $this->countLogs($oldMember), 'a shift log and a start of cycle log');
        $this->assertSame(1, $this->countLogs($newMember), 'a member whose first shift is recent has no start of cycle');
        $this->assertSame(0, $this->countLogs($neverShifted));
    }

    public function testFixTimeLogOnlyAddsTheLogsThatAreMissing(): void
    {
        $member = MembershipBuilder::aMembership()->withFirstShiftDate(new \DateTime('2020-01-06'))->build();
        static::persist($member);
        $logged = $this->aShiftOf($member, '-3 days 09:00');
        $this->aShiftOf($member, '-2 days 09:00'); // no log yet
        $log = new TimeLog();
        $log->setMembership($member);
        $log->setShift($logged);
        $log->setTime(180);
        $log->setType(TimeLog::TYPE_SHIFT_VALIDATED);
        $log->setCreatedAt(new \DateTime('-3 days'));
        static::persist($log);
        static::entityManager()->clear(); // the command reads the time logs of the membership: load them from the database

        $first = $this->runCommand('app:user:fix_time_log');
        static::entityManager()->clear(); // a second run is another process
        $second = $this->runCommand('app:user:fix_time_log');

        $this->assertStringContainsString('1 logs de créneaux réalisés créés', $first->getDisplay());
        $this->assertStringContainsString('0 logs de créneaux réalisés créés', $second->getDisplay());
        $this->assertSame(2, $this->countLogs($member));
        $this->assertSame(360, $this->shiftMinutesOf($member));
    }

    // ---------------------------------------------------------------- app:shift:fix_missing_position

    public function testAShiftWithoutPositionGetsThePositionOfItsPeriodAndOnlyOnePerDay(): void
    {
        $this->withEnv('CYCLE_TYPE', '');
        $job = $this->aJob();
        $formation = $this->aFormation('Caisse');
        $otherFormation = $this->aFormation('Rangement');
        $wednesday = $this->aPosition($job, 2, '09:00', '12:00', $formation);
        $sunday = $this->aPosition($job, 6, '09:00', '12:00', $formation);

        $matching = $this->aPositionlessShift($job, '2030-03-06 09:00', $formation);
        $twin = $this->aPositionlessShift($job, '2030-03-06 09:00', $formation); // identical position of the same period
        $onSunday = $this->aPositionlessShift($job, '2030-03-10 09:00', $formation);
        $monday = $this->aPositionlessShift($job, '2030-03-04 09:00', $formation);
        $otherHours = $this->aPositionlessShift($job, '2030-03-06 14:00', $formation);
        $otherFormationShift = $this->aPositionlessShift($job, '2030-03-06 09:00', $otherFormation);

        $tester = $this->runCommand('app:shift:fix_missing_position');

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('2 créneaux réparés', $tester->getDisplay());
        $em = static::entityManager();
        $em->clear();
        $position = static function (Shift $shift) use ($em) {
            $found = $em->find(Shift::class, $shift->getId())->getPosition();

            return $found ? $found->getId() : null;
        };
        $this->assertSame([$wednesday->getId()], array_values(array_filter([$position($matching), $position($twin)])), 'one of the two identical shifts of the Wednesday');
        $this->assertSame($sunday->getId(), $position($onSunday), 'Sunday is day 6 of the periods and 0 of MySQL');
        foreach ([$monday, $otherHours, $otherFormationShift] as $untouched) {
            $this->assertNull($position($untouched));
        }
    }

    public function testADryRunChangesNothing(): void
    {
        $this->withEnv('CYCLE_TYPE', '');
        $job = $this->aJob();
        $formation = $this->aFormation('Caisse');
        $this->aPosition($job, 2, '09:00', '12:00', $formation);
        $shift = $this->aPositionlessShift($job, '2030-03-06 09:00', $formation);

        $dry = $this->runCommand('app:shift:fix_missing_position', ['--dry_run' => true]);

        $this->assertSame(0, $dry->getStatusCode());
        $this->assertStringContainsString("Dry run: won't impact the database", $dry->getDisplay());
        $em = static::entityManager();
        $em->clear();
        $this->assertNull($em->find(Shift::class, $shift->getId())->getPosition());
    }

    /**
     * @setting CYCLE_TYPE=abcd
     */
    public function testACycleOfWeeksIsRefused(): void
    {
        $job = $this->aJob();
        $formation = $this->aFormation('Caisse');
        $this->aPosition($job, 2, '09:00', '12:00', $formation);
        $shift = $this->aPositionlessShift($job, '2030-03-06 09:00', $formation);

        $tester = $this->runCommand('app:shift:fix_missing_position');

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('only works for coops without cycle_type', $tester->getDisplay());
        $em = static::entityManager();
        $em->clear();
        $this->assertNull($em->find(Shift::class, $shift->getId())->getPosition());
    }

    // ---------------------------------------------------------------- app:helloasso:payment

    public function testTheOrphanPaymentsAreListedAndThePaidOnesAreNot(): void
    {
        $membership = MembershipBuilder::aMembership()->build();
        static::persist($membership);
        $orphan = $this->aPayment(1001, 'Marie', 'Dupont', 'marie@example.org');
        $paid = $this->aPayment(1002, 'Paul', 'Martin', 'paul@example.org');
        $paid->setRegistration($membership->getRegistrations()->first());
        static::persist($paid);

        $tester = $this->runCommand('app:helloasso:payment', ['--list_orphan' => true]);

        $this->assertStringContainsString('Listing orphan payments below (1)', $tester->getDisplay());
        $this->assertStringContainsString('#' . $orphan->getId() . ' - marie@example.org - marie DUPONT - 05/03/30 09:30', $tester->getDisplay());
        $this->assertStringNotContainsString('paul@example.org', $tester->getDisplay());
    }

    public function testNothingIsListedWhenThereIsNoOrphan(): void
    {
        $tester = $this->runCommand('app:helloasso:payment', ['--list_orphan' => true]);

        $this->assertStringContainsString('No orphan found !', $tester->getDisplay());
    }

    public function testSaveAfterRelaunchesTheEventOfAnExistingPaymentOnly(): void
    {
        $this->spyOn(HelloassoEvent::PAYMENT_AFTER_SAVE);
        $payment = $this->aPayment(1001, 'Marie', 'Dupont', 'marie@example.org');

        $missing = $this->runCommand('app:helloasso:payment', ['save_after_id' => '999999']);
        $this->assertStringContainsString('No payement found for id #999999', $missing->getDisplay());
        $this->assertSame([], $this->dispatched(HelloassoEvent::PAYMENT_AFTER_SAVE));

        $found = $this->runCommand('app:helloasso:payment', ['save_after_id' => (string) $payment->getId()]);
        $this->assertStringContainsString('will be triggered on payment id #' . $payment->getId(), $found->getDisplay());
        $events = $this->dispatched(HelloassoEvent::PAYMENT_AFTER_SAVE);
        $this->assertCount(1, $events);
        $this->assertSame($payment->getId(), $events[0]->getPayment()->getId());
    }

    // ---------------------------------------------------------------- helpers

    private function secondBeneficiary(Membership $membership): Beneficiary
    {
        foreach ($membership->getBeneficiaries() as $beneficiary) {
            if ($beneficiary->getId() !== $membership->getMainBeneficiary()->getId()) {
                return $beneficiary;
            }
        }
        $this->fail('the membership has no second beneficiary');
    }

    private function aFreeLog(?Shift $shift, ?string $shiftString): ShiftFreeLog
    {
        $log = new ShiftFreeLog();
        $log->setShift($shift);
        $log->setShiftString($shiftString);
        $log->setFixe(false);

        return static::persist($log);
    }

    private function aShiftOf(Membership $membership, string $start): Shift
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->bookedBy($membership->getMainBeneficiary())->build();
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    private function countLogs(Membership $membership): int
    {
        return count(static::entityManager()->getRepository(TimeLog::class)->findBy(['membership' => $membership->getId()]));
    }

    private function shiftMinutesOf(Membership $membership): int
    {
        return array_sum(array_map(static function (TimeLog $log) {
            return $log->getTime();
        }, static::entityManager()->getRepository(TimeLog::class)->findBy(['membership' => $membership->getId(), 'type' => TimeLog::TYPE_SHIFT_VALIDATED])));
    }

    private function aJob(): Job
    {
        $job = new Job();
        $job->setName('job-' . uniqid());
        $job->setColor('#cccccc');
        $job->setMinShifterAlert(2);
        $job->setEnabled(true);

        return static::persist($job);
    }

    private function aFormation(string $name): Formation
    {
        $formation = new Formation();
        $formation->setName($name);

        return static::persist($formation);
    }

    private function aPosition(Job $job, int $dayOfWeek, string $start, string $end, Formation $formation): PeriodPosition
    {
        $period = new Period();
        $period->setDayOfWeek($dayOfWeek);
        $period->setStart(new \DateTime($start));
        $period->setEnd(new \DateTime($end));
        $period->setJob($job);
        $position = new PeriodPosition();
        $position->setPeriod($period);
        $position->setFormation($formation);
        $position->setWeekCycle(null);
        $period->addPosition($position);
        static::persist($period, $position);

        return $position;
    }

    private function aPositionlessShift(Job $job, string $start, Formation $formation): Shift
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->forJob($job)->build();
        $shift->setFormation($formation);
        static::persist($shift);

        return $shift;
    }

    private function aPayment(int $paymentId, string $first, string $last, string $email): HelloassoPayment
    {
        $payment = new HelloassoPayment();
        $payment->setPaymentId($paymentId);
        $payment->setDate(new \DateTime('2030-03-05 09:30'));
        $payment->setAmount(10.0);
        $payment->setEmail($email);
        $payment->setPayerFirstName($first);
        $payment->setPayerLastName($last);
        $payment->setStatus('Authorized');
        $payment->setCreatedAt(new \DateTime());

        return static::persist($payment);
    }
}
