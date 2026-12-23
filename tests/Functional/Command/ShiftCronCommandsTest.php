<?php

namespace App\Tests\Functional\Command;

use App\Entity\Beneficiary;
use App\Entity\Job;
use App\Entity\Shift;
use App\Entity\TimeLog;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The daily crons that warn the shifters and the team about the shifts:
 * app:shift:reminder, app:shift:send_alerts, app:shift:send_late_shifters.
 *
 * The mails come out of the null transport and are read back with
 * sentEmails(); no Mattermost URL is ever given, so nothing leaves the host.
 *
 * @internal
 */
class ShiftCronCommandsTest extends CommandTestCase
{
    private const DAY = '2030-03-05';

    // ---------------------------------------------------------------- app:shift:reminder

    public function testTheReminderGoesToTheShiftersOfTheGivenDayOnly(): void
    {
        $today = $this->aBeneficiary('reminded@example.org');
        $tomorrow = $this->aBeneficiary('tomorrow@example.org');
        $yesterday = $this->aBeneficiary('yesterday@example.org');
        $this->aShift('2030-03-05 09:00', 180, $today);
        $this->aShift('2030-03-05 14:00', 180, null); // nobody to remind
        $this->aShift('2030-03-06 09:00', 180, $tomorrow);
        $this->aShift('2030-03-04 22:00', 120, $yesterday);

        $tester = $this->runCommand('app:shift:reminder', ['date' => self::DAY]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertSame(['reminded@example.org'], $this->recipients());
        $email = $this->sentEmails()[0];
        $this->assertSame('[ESPACE MEMBRES] Ton créneau', $email->getSubject());
        $this->assertSame('creneaux@yourcoop.local', $email->getFrom()[0]->getAddress());
        $this->assertStringContainsString('1 email envoyé', $tester->getDisplay());
        $this->assertStringContainsString('Shift reminder for 2 créneaux', $tester->getDisplay());
    }

    public function testAFreeShiftIsNotRemindedToAnyone(): void
    {
        $this->aShift('2030-03-05 09:00', 180, null);

        $tester = $this->runCommand('app:shift:reminder', ['date' => self::DAY]);

        $this->assertSame([], $this->sentEmails());
        $this->assertStringContainsString('0 email envoyé', $tester->getDisplay());
    }

    /**
     * @dataProvider wrongDateProvider
     */
    public function testTheReminderRefusesAWrongDateAndSendsNothing(string $date): void
    {
        $this->aShift('2030-03-05 09:00', 180, $this->aBeneficiary('reminded@example.org'));

        $tester = $this->runCommand('app:shift:reminder', ['date' => $date]);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertStringContainsString('wrong date format', $tester->getDisplay());
        $this->assertSame([], $this->sentEmails());
    }

    public function wrongDateProvider(): array
    {
        return [
            'unpadded month and day' => ['2030-3-5'],
            'day first' => ['05-03-2030'],
            'impossible day' => ['2030-02-31'],
            'text' => ['tomorrow'],
        ];
    }

    // ---------------------------------------------------------------- app:shift:send_alerts

    public function testAnAlertIsRaisedForEachBucketBelowTheThresholdOfItsJobThatIsNotFull(): void
    {
        [$job, $other] = $this->aScenarioOfBuckets();

        $tester = $this->runCommand('app:shift:send_alerts', [
            'date' => self::DAY,
            'jobs' => $job->getId() . ',' . $other->getId(),
            '--emails' => 'team@example.org,lead@example.org',
        ]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Found 3 alerts to send', $tester->getDisplay());
        $this->assertStringContainsString('Email(s) sent', $tester->getDisplay());
        $this->assertCount(1, $this->sentEmails());

        $email = $this->sentEmails()[0];
        $this->assertStringStartsWith('[ALERTE CRENEAUX]', $email->getSubject());
        $this->assertSame('creneaux@yourcoop.local', $email->getFrom()[0]->getAddress());
        $this->assertSame(['team@example.org', 'lead@example.org'], $this->recipients());
        $body = $email->getHtmlBody();
        $this->assertSame(1, substr_count($body, '1 personne inscrite sur 3'));
        $this->assertSame(1, substr_count($body, '0 personne inscrite sur 2'));
        $this->assertSame(1, substr_count($body, '2 personnes inscrites sur 3'));
        // Full buckets, the other day and the job that was not asked for raise nothing.
        $this->assertSame(3, substr_count($body, 'inscrite'));
    }

    public function testNoMailIsSentWhenNoBucketNeedsAnAlert(): void
    {
        $job = $this->aJob(2);
        $this->aShift('2030-03-05 09:00', 180, $this->aBeneficiary('a@example.org'), $job);
        $this->aShift('2030-03-05 09:00', 180, $this->aBeneficiary('b@example.org'), $job);

        $tester = $this->runCommand('app:shift:send_alerts', [
            'date' => self::DAY,
            'jobs' => (string) $job->getId(),
            '--emails' => 'team@example.org',
        ]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('No shift alert to send', $tester->getDisplay());
        $this->assertSame([], $this->sentEmails());
    }

    public function testWithoutRecipientsTheAlertsAreCountedButNoMailIsSent(): void
    {
        [$job] = $this->aScenarioOfBuckets();

        $tester = $this->runCommand('app:shift:send_alerts', ['date' => self::DAY, 'jobs' => (string) $job->getId()]);

        $this->assertStringContainsString('Found 2 alerts to send', $tester->getDisplay());
        $this->assertStringNotContainsString('Email(s) sent', $tester->getDisplay());
        $this->assertStringNotContainsString('Mattermost', $tester->getDisplay());
        $this->assertSame([], $this->sentEmails());
    }

    public function testTheAlertsRefuseAWrongDate(): void
    {
        [$job] = $this->aScenarioOfBuckets();

        $tester = $this->runCommand('app:shift:send_alerts', [
            'date' => '2030-3-5',
            'jobs' => (string) $job->getId(),
            '--emails' => 'team@example.org',
        ]);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertSame([], $this->sentEmails());
    }

    // ---------------------------------------------------------------- app:shift:send_late_shifters

    public function testTheLateShiftersMailListsOnlyTheMembersWhoseCounterIsBelowTheThreshold(): void
    {
        // The test configuration sets the threshold at -9 hours (-540 minutes).
        $this->aMemberWithCounter('Retard', -600);
        $this->aMemberWithCounter('Epargne', -600, [TimeLog::TYPE_SAVING => 5000]); // savings are not counted
        $this->aMemberWithCounter('Juste', -540);
        $this->aMemberWithCounter('Ponctuel', -300);
        $this->aMemberWithCounter('Gele', -900, [], static function (MembershipBuilder $builder) {
            $builder->frozen();
        });
        $this->aMemberWithCounter('Parti', -900, [], static function (MembershipBuilder $builder) {
            $builder->withdrawn();
        });
        $this->aMemberWithCounter('Admin', -900, [], static function (MembershipBuilder $builder) {
            $builder->withMemberNumber(0);
        });
        static::persist(MembershipBuilder::aMembership()->withMemberNumber(777)->build()); // no time log at all

        $tester = $this->runCommand('app:shift:send_late_shifters', ['--emails' => 'ambassador@example.org']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Found 2 alerts to send', $tester->getDisplay());
        $this->assertSame(['ambassador@example.org'], $this->recipients());
        $body = $this->sentEmails()[0]->getHtmlBody();
        $this->assertStringContainsString('RETARD', strtoupper($body));
        $this->assertStringContainsString('EPARGNE', strtoupper($body));
        foreach (['Juste', 'Ponctuel', 'Gele', 'Parti', 'Admin'] as $notLate) {
            $this->assertStringNotContainsString(strtoupper($notLate), strtoupper($body));
        }
        $this->assertSame(2, substr_count(strtolower($body), 'compteur de'));
        // Both are ten hours behind: the mail tells by how much.
        $this->assertSame(2, substr_count($body, '-10h00'), strip_tags($body));
    }

    public function testNothingIsSentWhenNobodyIsLateOrWhenNoRecipientIsGiven(): void
    {
        $this->aMemberWithCounter('Ponctuel', -300);

        $none = $this->runCommand('app:shift:send_late_shifters', ['--emails' => 'ambassador@example.org']);
        $this->assertStringContainsString('No shift alert to send', $none->getDisplay());

        $this->aMemberWithCounter('Retard', -600);
        $noRecipient = $this->runCommand('app:shift:send_late_shifters');
        $this->assertStringContainsString('Found 1 alerts to send', $noRecipient->getDisplay());
        $this->assertStringNotContainsString('Email(s) sent', $noRecipient->getDisplay());
        $this->assertSame([], $this->sentEmails());
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @return string[] the "To" addresses of the first mail sent
     */
    private function recipients(): array
    {
        $this->assertNotEmpty($this->sentEmails(), 'a mail was expected');

        return array_map(static function ($address) {
            return $address->getAddress();
        }, $this->sentEmails()[0]->getTo());
    }

    private function aBeneficiary(string $email): Beneficiary
    {
        $membership = MembershipBuilder::aMembership()
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withEmail($email)))
            ->build()
        ;

        return static::persist($membership)->getMainBeneficiary();
    }

    private function aJob(int $minShifterAlert): Job
    {
        $job = new Job();
        $job->setName('job-' . uniqid());
        $job->setColor('#cccccc');
        $job->setMinShifterAlert($minShifterAlert);
        $job->setEnabled(true);

        return static::persist($job);
    }

    private function aShift(string $start, int $minutes, ?Beneficiary $shifter, ?Job $job = null): Shift
    {
        $builder = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->lasting($minutes);
        if (null !== $job) {
            $builder->forJob($job);
        }
        if (null !== $shifter) {
            $builder->bookedBy($shifter);
        }
        $shift = $builder->build();
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    /**
     * Buckets of DAY: job A alerts at 2 shifters, job B at 3, job C is not
     * asked for. Alerts expected for A and B: 3 (1 of 3, 0 of 2, 2 of 3).
     * Only the first job alone gives 2.
     *
     * @return Job[] A, B, C
     */
    private function aScenarioOfBuckets(): array
    {
        $a = $this->aJob(2);
        $b = $this->aJob(3);
        $c = $this->aJob(2);
        $people = [];
        for ($i = 0; $i < 4; ++$i) {
            $people[] = $this->aBeneficiary('shifter' . $i . '@example.org');
        }

        // A, 09:00: 1 booked of 3 -> alert
        $this->aShift('2030-03-05 09:00', 180, $people[0], $a);
        $this->aShift('2030-03-05 09:00', 180, null, $a);
        $this->aShift('2030-03-05 09:00', 180, null, $a);
        // A, 14:00: 2 booked of 3 -> enough, the threshold is reached
        $this->aShift('2030-03-05 14:00', 180, $people[0], $a);
        $this->aShift('2030-03-05 14:00', 180, $people[1], $a);
        $this->aShift('2030-03-05 14:00', 180, null, $a);
        // A, 18:00: 0 booked of 2 -> alert
        $this->aShift('2030-03-05 18:00', 180, null, $a);
        $this->aShift('2030-03-05 18:00', 180, null, $a);
        // A, other day: not looked at
        $this->aShift('2030-03-06 09:00', 180, null, $a);
        // B, 09:00: 2 booked of 3, threshold 3 -> alert (plural)
        $this->aShift('2030-03-05 09:00', 180, $people[2], $b);
        $this->aShift('2030-03-05 09:00', 180, $people[3], $b);
        $this->aShift('2030-03-05 09:00', 180, null, $b);
        // B, 14:00: 2 booked of 2 under threshold 3, but everybody is there -> no alert
        $this->aShift('2030-03-05 14:00', 180, $people[2], $b);
        $this->aShift('2030-03-05 14:00', 180, $people[3], $b);
        // C: not part of the jobs asked for
        $this->aShift('2030-03-05 09:00', 180, null, $c);

        return [$a, $b, $c];
    }

    /**
     * A member whose time log counter is the sum of the given minutes.
     *
     * @param array<int, int> $otherLogs minutes by time log type
     */
    private function aMemberWithCounter(string $lastname, int $minutes, array $otherLogs = [], ?callable $customize = null)
    {
        $builder = MembershipBuilder::aMembership()
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Test', $lastname))
        ;
        if ($customize) {
            $customize($builder);
        }
        $membership = static::persist($builder->build());

        $logs = [TimeLog::TYPE_CUSTOM => $minutes] + $otherLogs;
        foreach ($logs as $type => $time) {
            $log = new TimeLog();
            $log->setMembership($membership);
            $log->setTime($time);
            $log->setType($type);
            $log->setCreatedAt(new \DateTime());
            // The command gets this same object back: its counter is summed from this collection.
            $membership->addTimeLog($log);
            static::persist($log);
        }

        return $membership;
    }
}
