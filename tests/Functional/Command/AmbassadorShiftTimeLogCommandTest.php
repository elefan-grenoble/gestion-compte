<?php

namespace App\Tests\Functional\Command;

use App\Entity\DynamicContent;
use App\Entity\TimeLog;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;

/**
 * app:shift:send_late_shifters mails the list of the late members, with the
 * dynamic content SHIFT_LATE_ALERT_EMAIL when the cooperative wrote one.
 *
 * @internal
 */
class AmbassadorShiftTimeLogCommandTest extends CommandTestCase
{
    public function testTheListIsSentWithTheDefaultText(): void
    {
        $this->aLateMember('Alice');

        $this->assertStringContainsString('- Compteur de #', $this->mailToTheAmbassadors());
    }

    public function testTheListIsSentWithTheTextOfTheCooperative(): void
    {
        $this->aLateMember('Alice');
        $this->setText('{% for m in membership_late_alerts %}{{ m.mainBeneficiary.firstname }} : {{ m.shiftTimeCount|duration_from_minutes }}{% endfor %}');

        $this->assertSame('Alice : -100h00', $this->mailToTheAmbassadors());
    }

    /**
     * The mail leaves at night: the ambassadors still get their list.
     */
    public function testTheListIsSentWithTheDefaultTextWhenTheOneOfTheCooperativeCannotBeUsed(): void
    {
        $this->aLateMember('Alice');
        $this->setText('{{ membership_late_alerts|json_encode }}');

        $this->assertStringContainsString('- Compteur de #', $this->mailToTheAmbassadors());
    }

    private function mailToTheAmbassadors(): string
    {
        $this->runCommand('app:shift:send_late_shifters', ['--emails' => 'ambassadors@example.org']);
        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);

        return trim($emails[0]->getHtmlBody());
    }

    private function aLateMember(string $firstname): void
    {
        $membership = static::persist(MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named($firstname, 'Martin'))->build());
        $log = new TimeLog();
        $log->setMembership($membership);
        $log->setType(TimeLog::TYPE_CUSTOM);
        $log->setTime(-100 * 60);
        $membership->addTimeLog($log);
        static::persist($log);
    }

    private function setText(string $text): void
    {
        $content = new DynamicContent();
        $content->setCode('SHIFT_LATE_ALERT_EMAIL');
        $content->setName('Late members');
        $content->setDescription('Late members');
        $content->setType('email');
        $content->setContent($text);
        static::persist($content);
    }
}
