<?php

namespace App\Tests\Functional\Command;

use App\Entity\AutomaticMailSetting;
use App\Entity\Beneficiary;
use App\Tests\Support\BeneficiarySeniorityHelpers;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use Symfony\Component\Mime\Email;

/**
 * app:user:no_longer_new sends the automatic mail "beneficiary-no-longer-new"
 * to the beneficiaries who stopped being new in the last days, once each.
 *
 * Test configuration: new for 3 months and 3 shifts (BENEFICIARY_NEW_MIN_*),
 * a shift is done once over (no card reader).
 *
 * @internal
 */
class NoLongerNewCommandTest extends CommandTestCase
{
    use BeneficiarySeniorityHelpers;

    private const SUBJECT = 'Bravo {{ beneficiary.firstname }} !';

    private const BODY = '<p>Bravo {{ beneficiary.firstname }}, tu connais la maison !</p>';

    public function testTheMailIsDisabledByDefault(): void
    {
        $beneficiary = $this->aBeneficiary('-6 months', ['-20 days', '-10 days', '-2 days']);

        $tester = $this->runCommand('app:user:no_longer_new');

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('is disabled', $tester->getDisplay());
        $this->assertSame([], $this->sentEmails());
        $this->assertNull($this->reload($beneficiary)->getNoLongerNewMailSentAt());
    }

    public function testSendsOnceToTheMembersWhoStoppedBeingNewInTheLastDays(): void
    {
        $this->enableTheMail(self::BODY);
        $thirdShiftDone = $this->aBeneficiary('-6 months', ['-20 days', '-10 days', '-2 days']);
        $seniorityReached = $this->aBeneficiary('-3 months -1 day', ['-80 days', '-70 days', '-60 days']);
        $this->aBeneficiary('-2 years', ['-400 days', '-390 days', '-380 days']); // no longer new for a long time
        $this->aBeneficiary('-6 months', ['-10 days', '-2 days']); // still new: 2 shifts
        $this->aBeneficiary('-2 months', ['-20 days', '-10 days', '-2 days']); // still new: 2 months
        $this->aBeneficiary('-6 months', ['-20 days', '-10 days', '-2 days'], true); // withdrawn

        $tester = $this->runCommand('app:user:no_longer_new');

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('2 mail(s) sent', $tester->getDisplay());
        $this->assertEqualsCanonicalizing([$thirdShiftDone->getEmail(), $seniorityReached->getEmail()], $this->recipients());
        $email = $this->sentEmails()[0];
        $this->assertMatchesRegularExpression('/^Bravo \S+ !$/', (string) $email->getSubject());
        $this->assertStringContainsString(', tu connais la maison !</p>', (string) $email->getHtmlBody());
        $this->assertNotNull($this->reload($thirdShiftDone)->getNoLongerNewMailSentAt());

        $tester = $this->runCommand('app:user:no_longer_new');

        $this->assertStringContainsString('0 mail(s) sent', $tester->getDisplay());
        $this->assertCount(2, $this->sentEmails(), 'never twice');
    }

    public function testDaysWidensTheLookBack(): void
    {
        $this->enableTheMail(self::BODY);
        $beneficiary = $this->aBeneficiary('-6 months', ['-30 days', '-20 days', '-10 days']);

        $this->runCommand('app:user:no_longer_new');
        $this->assertSame([], $this->sentEmails());

        $this->runCommand('app:user:no_longer_new', ['--days' => 15]);
        $this->assertSame([$beneficiary->getEmail()], $this->recipients());
    }

    /**
     * @dataProvider emptyMails
     */
    public function testAnEmptyMailIsNotSentAndNotMarkedAsSent(?string $subject, ?string $body): void
    {
        // Enabled without writing it (only possible in the database: the admin refuses it).
        $this->enableTheMail($body, $subject);
        $beneficiary = $this->aBeneficiary('-6 months', ['-20 days', '-10 days', '-2 days']);

        $tester = $this->runCommand('app:user:no_longer_new');

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertSame([], $this->sentEmails());
        $this->assertNull($this->reload($beneficiary)->getNoLongerNewMailSentAt());
    }

    public function emptyMails(): array
    {
        return [
            'no subject' => [null, self::BODY],
            'no body' => [self::SUBJECT, null],
        ];
    }

    /**
     * @param string[] $shiftEnds when each done shift ended
     */
    private function aBeneficiary(string $createdAt, array $shiftEnds, bool $withdrawn = false): Beneficiary
    {
        $membership = MembershipBuilder::aMembership()->withdrawn($withdrawn)->build();
        $beneficiary = $membership->getMainBeneficiary();
        $this->backdate($beneficiary, new \DateTime($createdAt));
        static::persist($membership);

        foreach ($shiftEnds as $end) {
            $shift = ShiftBuilder::aShift()->startingAt((new \DateTime($end))->modify('-3 hours'))->lasting(180)->bookedBy($beneficiary)->build();
            static::persist($shift->getJob(), $shift);
        }

        return $beneficiary;
    }

    private function enableTheMail(?string $body, ?string $subject = self::SUBJECT): void
    {
        static::persist((new AutomaticMailSetting('beneficiary-no-longer-new'))->setEnabled(true)->setSubject($subject)->setBody($body));
    }

    /**
     * @return string[]
     */
    private function recipients(): array
    {
        return array_map(static function (Email $email): string {
            return $email->getTo()[0]->getAddress();
        }, $this->sentEmails());
    }

    private function reload(Beneficiary $beneficiary): Beneficiary
    {
        $em = static::entityManager();
        $em->clear();

        return $em->find(Beneficiary::class, $beneficiary->getId());
    }
}
