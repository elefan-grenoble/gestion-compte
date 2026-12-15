<?php

namespace App\Tests\Integration\Mail;

use App\Entity\AutomaticMailSetting;
use App\Mail\AutomaticMailer;
use App\Tests\Support\PersistsEntities;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mime\Email;

/**
 * The settings of the admin applied when an automatic mail leaves: disabled,
 * other subject, other body. The real mailer (null transport) records the
 * messages for the mailer assertions.
 *
 * "pre-membership-invite" is a mail that can be disabled, "helloasso-unknown-payer"
 * one that cannot (see AutomaticMailCatalog).
 *
 * @internal
 */
class AutomaticMailerTest extends KernelTestCase
{
    use MailerAssertionsTrait;
    use PersistsEntities;

    private const CONTEXT = ['register_url' => 'https://example.org/register', 'dynamicContent' => 'Texte de la coop'];

    protected function setUp(): void
    {
        static::bootKernel();
    }

    public function testWithoutSettingTheMailOfTheCodeLeaves(): void
    {
        $this->assertTrue($this->mailer()->send('pre-membership-invite', $this->email(), self::CONTEXT));

        $email = $this->theOnlyEmail();
        $this->assertSame('Sujet du code', $email->getSubject());
        $this->assertEmailHtmlBodyContains($email, 'https://example.org/register');
    }

    public function testADisabledMailDoesNotLeave(): void
    {
        $this->setting('pre-membership-invite')->setEnabled(false);
        static::entityManager()->flush();

        $this->assertFalse($this->mailer()->send('pre-membership-invite', $this->email(), self::CONTEXT));

        $this->assertEmailCount(0);
    }

    public function testAMandatoryMailLeavesEvenIfDisabled(): void
    {
        $this->setting('helloasso-unknown-payer')->setEnabled(false);
        static::entityManager()->flush();

        $this->assertTrue($this->mailer()->send('helloasso-unknown-payer', $this->email(), [
            'firstname' => 'Camille', 'email' => 'camille@example.org', 'project_name' => 'La coop', 'url' => 'https://example.org/resolve',
        ]));

        $this->assertEmailCount(1);
    }

    public function testTheSubjectAndTheBodyOfTheAdminAreRenderedWithTheVariables(): void
    {
        $this->setting('pre-membership-invite')
            ->setSubject('Bienvenue chez {{ project_name }} <3 l\'épicerie')
            ->setBody('<p>Inscris-toi : <a href="{{ register_url }}">ici</a></p>{{ dynamicContent }}')
        ;
        static::entityManager()->flush();

        $this->mailer()->send('pre-membership-invite', $this->email(), self::CONTEXT);

        $email = $this->theOnlyEmail();
        // plain text: no HTML entity, no tag
        $this->assertSame('Bienvenue chez ' . static::$container->getParameter('project_name') . ' <3 l\'épicerie', $email->getSubject());
        $this->assertSame('<p>Inscris-toi : <a href="https://example.org/register">ici</a></p>Texte de la coop', $email->getHtmlBody());
    }

    public function testTheVariablesOfTheSubjectAreNotHtmlEscaped(): void
    {
        $this->setting('pre-membership-invite')->setSubject("Un mot de {{ dynamicContent }}\n  pour toi");
        static::entityManager()->flush();

        $this->mailer()->send('pre-membership-invite', $this->email(), ['dynamicContent' => "l'épicerie & co"] + self::CONTEXT);

        $this->assertSame("Un mot de l'épicerie & co pour toi", $this->theOnlyEmail()->getSubject());
    }

    public function testABodyThatDoesNotRenderFallsBackOnTheOneOfTheCode(): void
    {
        $this->setting('pre-membership-invite')
            ->setSubject('{{ unknown_variable.name }}')
            ->setBody('{% if %}')
        ;
        static::entityManager()->flush();

        $this->assertTrue($this->mailer()->send('pre-membership-invite', $this->email(), self::CONTEXT));

        $email = $this->theOnlyEmail();
        $this->assertSame('Sujet du code', $email->getSubject());
        $this->assertEmailHtmlBodyContains($email, 'https://example.org/register');
    }

    public function testAMailDisabledByDefaultLeavesOnlyOnceEnabled(): void
    {
        $context = ['beneficiary' => null, 'home_url' => 'https://example.org/'];
        $this->assertFalse($this->mailer()->isSent('beneficiary-no-longer-new'));
        $this->assertFalse($this->mailer()->send('beneficiary-no-longer-new', $this->email(), $context));

        $this->setting('beneficiary-no-longer-new')->setEnabled(true)->setSubject('Bravo')->setBody('<p>Bravo, et à bientôt sur {{ home_url }}</p>');
        static::entityManager()->flush();

        $this->assertTrue($this->mailer()->isSent('beneficiary-no-longer-new'));
        $this->assertTrue($this->mailer()->send('beneficiary-no-longer-new', $this->email(), $context));
        $email = $this->theOnlyEmail();
        $this->assertSame('Bravo', $email->getSubject());
        $this->assertEmailHtmlBodyContains($email, 'Bravo, et à bientôt sur https://example.org/');
    }

    public function testAnEmptySubjectDoesNotLeave(): void
    {
        $this->setting('beneficiary-no-longer-new')->setEnabled(true)->setBody('<p>Bravo</p>');
        static::entityManager()->flush();

        $this->assertFalse($this->mailer()->send('beneficiary-no-longer-new', (new Email())->subject('')->from('membres@yourcoop.local')->to('camille@example.org'), ['beneficiary' => null, 'home_url' => 'https://example.org/']));

        $this->assertEmailCount(0);
    }

    public function testAnEmptyBodyDoesNotLeave(): void
    {
        $this->setting('beneficiary-no-longer-new')->setEnabled(true)->setSubject('Bravo');
        static::entityManager()->flush();

        $this->assertFalse($this->mailer()->send('beneficiary-no-longer-new', $this->email(), ['beneficiary' => null, 'home_url' => 'https://example.org/']));

        $this->assertEmailCount(0);
    }

    public function testAnUnknownMailIsAProgrammingError(): void
    {
        $this->expectException(\LogicException::class);

        $this->mailer()->send('no-such-mail', $this->email(), []);
    }

    private function mailer(): AutomaticMailer
    {
        return static::$container->get(AutomaticMailer::class);
    }

    private function email(): Email
    {
        return (new Email())->subject('Sujet du code')->from('membres@yourcoop.local')->to('camille@example.org');
    }

    private function setting(string $code): AutomaticMailSetting
    {
        return static::persist(new AutomaticMailSetting($code));
    }

    private function theOnlyEmail(): Email
    {
        $this->assertEmailCount(1);

        return $this->getMailerMessage(0);
    }
}
