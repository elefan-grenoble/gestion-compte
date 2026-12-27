<?php

namespace App\Tests\Functional\Command;

use App\Entity\Code;
use App\Entity\User;
use App\Helper\SwipeCard;
use App\Tests\Support\Builder\UserBuilder;

/**
 * app:code:verify_change (cron, every evening with --last_run 24) reminds the
 * person who generated the last key box code to confirm that the physical
 * code was changed, when several codes are still open.
 *
 * @internal
 */
class VerifyCodeChangeCommandTest extends CommandTestCase
{
    public function testTheRegistrarOfTheLastCodeReceivesTheReminderWithAWorkingLink(): void
    {
        $older = $this->anAdmin('older-admin');
        $last = $this->anAdmin('last-admin');
        $this->aCode($older, '-30 hours');
        $newest = $this->aCode($last, '-2 hours');

        $tester = $this->runCommand('app:code:verify_change', ['--last_run' => '24']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertCount(1, $this->sentEmails());
        $email = $this->sentEmails()[0];
        $this->assertSame(['last-admin@example.org'], array_map(static function ($address) {
            return $address->getAddress();
        }, $email->getTo()));
        $this->assertSame('creneaux@yourcoop.local', $email->getFrom()[0]->getAddress());
        $this->assertStringContainsString('As tu réussi à changer le code', $email->getSubject());

        // The link of the mail carries the registrar and the code to confirm.
        $this->assertSame(1, preg_match('~href="([^"]*/codes/close_all\?token=([^"]+))"~', $email->getHtmlBody(), $found), 'the confirmation link is in the mail');
        $this->assertStringStartsWith('http', $found[1]);
        $decoded = static::$container->get(SwipeCard::class)->vigenereDecode(urldecode(html_entity_decode($found[2])));
        $this->assertStringStartsWith('last-admin,code:' . $newest->getId() . ',ts:', $decoded);
    }

    public function testNothingIsSentWhenASingleCodeIsOpen(): void
    {
        $admin = $this->anAdmin('only-admin');
        $this->aCode($admin, '-2 hours');
        $this->aCode($admin, '-5 hours', true); // closed codes do not count

        $tester = $this->runCommand('app:code:verify_change');

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertSame([], $this->sentEmails());
        $this->assertStringNotContainsString('more than one open code', $tester->getDisplay());
    }

    public function testNothingIsSentWhenTheLastCodeIsOlderThanTheLastRun(): void
    {
        $admin = $this->anAdmin('admin');
        $this->aCode($admin, '-60 hours');
        $this->aCode($admin, '-30 hours');

        $tester = $this->runCommand('app:code:verify_change', ['--last_run' => '24']);

        $this->assertSame([], $this->sentEmails());
        $this->assertStringContainsString('code is too old, no warning send', $tester->getDisplay());
    }

    public function testALongerLastRunWindowCoversAnOlderCode(): void
    {
        $admin = $this->anAdmin('admin');
        $this->aCode($admin, '-60 hours');
        $this->aCode($admin, '-30 hours');

        $this->runCommand('app:code:verify_change', ['--last_run' => '48']);

        $this->assertCount(1, $this->sentEmails());
    }

    public function testNothingIsSentWhenTheRegistrarCannotSeeTheOlderOpenCodes(): void
    {
        $someoneElse = $this->anAdmin('someone-else');
        $plainUser = static::persist(UserBuilder::aUser()->withUsername('plain')->withEmail('plain@example.org')->build());
        $this->aCode($someoneElse, '-30 hours');
        $this->aCode($plainUser, '-1 hours');

        $tester = $this->runCommand('app:code:verify_change');

        $this->assertSame([], $this->sentEmails());
        $this->assertStringContainsString('not visible for this user', $tester->getDisplay());
    }

    private function anAdmin(string $username): User
    {
        return static::persist(UserBuilder::aUser()->withUsername($username)->withEmail($username . '@example.org')->withRoles('ROLE_ADMIN')->build());
    }

    private function aCode(User $registrar, string $createdAt, bool $closed = false): Code
    {
        $code = new Code();
        $code->setValue((string) random_int(1000, 9999));
        $code->setRegistrar($registrar);
        $code->setClosed($closed ? 1 : 0);
        $code->setCreatedAt(new \DateTime($createdAt));

        return static::persist($code);
    }
}
