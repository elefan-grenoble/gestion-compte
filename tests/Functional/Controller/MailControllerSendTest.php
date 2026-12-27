<?php

namespace App\Tests\Functional\Controller;

use App\Entity\EmailLog;
use App\Entity\EmailTemplate;
use App\Mail\MailQueueStatus;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;

/**
 * The admin page "send a mail" (POST /admin/mail/send): sent at once, or put in
 * the queue of the background sending when MAIL_QUEUE_ENABLED is on and the
 * crontab runs the command that sends the queue.
 *
 * @internal
 */
class MailControllerSendTest extends FunctionalTestCase
{
    /** @var null|false|string */
    private $originalQueueSetting;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalQueueSetting = $_ENV['MAIL_QUEUE_ENABLED'] ?? getenv('MAIL_QUEUE_ENABLED');
    }

    protected function tearDown(): void
    {
        $this->queueEnabled(false === $this->originalQueueSetting || null === $this->originalQueueSetting ? null : (string) $this->originalQueueSetting);
        $this->queueStatus()->reset();
        parent::tearDown();
    }

    public function testWithoutTheQueueTheMailsAreSentDuringTheRequest(): void
    {
        $this->queueEnabled('0');
        $client = $this->loginAs('admin');

        $this->send($client, ['Alice Queue', 'Bruno Queue']);

        $this->assertSame([EmailLog::STATUS_SENT, EmailLog::STATUS_SENT], $this->statuses('Hello queue'));
        $flashes = $client->getContainer()->get('session')->getFlashBag()->peekAll();
        $this->assertSame(['2 messages envoyés'], $flashes['success']);
    }

    public function testWithTheQueueTheMailsWaitInTheHistoryAndTheAnswerIsImmediate(): void
    {
        $this->queueEnabled('1');
        $client = $this->loginAs('admin');
        $this->queueStatus()->touch();

        $this->send($client, ['Chloé Queue', 'David Queue', 'Emma Queue']);

        $this->assertSame([EmailLog::STATUS_QUEUED, EmailLog::STATUS_QUEUED, EmailLog::STATUS_QUEUED], $this->statuses('Hello queue'));
        $flashes = $client->getContainer()->get('session')->getFlashBag()->peekAll();
        $this->assertStringContainsString('3 messages en file d\'envoi', $flashes['success'][0]);
        $this->assertStringContainsString('<a href="/admin/mails/historique/"', $flashes['success'][0], 'The history is one click away.');
        $this->assertTrue($client->getResponse()->isRedirect('/admin/mail/'));

        $batchIds = array_unique(static::$container->get('doctrine')->getConnection()->fetchFirstColumn("SELECT batch_id FROM email_log WHERE subject = 'Hello queue'"));
        $this->assertCount(1, $batchIds, 'The mails of one sending form one group.');
    }

    public function testWithoutTheCrontabTheMailsAreSentAtOnceWhateverTheEnvironmentSays(): void
    {
        $this->queueEnabled('1');
        $client = $this->loginAs('admin');
        $this->queueStatus()->reset();

        $this->send($client, ['Karine Queue', 'Louis Queue']);

        $this->assertSame([EmailLog::STATUS_SENT, EmailLog::STATUS_SENT], $this->statuses('Hello queue'), 'No run of app:mail:send-pending: nobody would send the queue.');
        $flashes = $client->getContainer()->get('session')->getFlashBag()->peekAll();
        $this->assertSame(['2 messages envoyés'], $flashes['success']);
    }

    public function testATextThatCannotBeUsedIsSentToNobodyAndComesBack(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $this->send($client, ['Nadia Queue', 'Omar Queue'], [
            'message' => 'Bonjour {{ beneficiary.firstname|json_encode }}',
            'cci' => '["guest@example.org"]',
        ]);

        $this->assertSame([], $this->statuses('Hello queue'));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('Aucun message envoyé. Le filtre « json_encode » n\'est pas disponible dans ce texte.', $crawler->text());
        $this->assertSame('Bonjour {{ beneficiary.firstname|json_encode }}', $crawler->filterXPath('//textarea[@name="form[message]"]')->text());
        $this->assertSame('Hello queue', $crawler->filterXPath('//input[@name="form[subject]"]')->attr('value'));
        $this->assertSame('["guest@example.org"]', $crawler->filterXPath('//input[@name="form[cci]"]')->attr('value'));
        $recipients = implode(' ', $crawler->filterXPath('//input[starts-with(@name, "form[to]")]')->extract(['value']));
        $this->assertStringContainsString('Nadia Queue', $recipients);
        $this->assertStringContainsString('Omar Queue', $recipients);
    }

    /**
     * The text can depend on the member: every mail is ready before the first one leaves.
     */
    public function testATextThatCannotBeUsedForOneMemberIsSentToNobody(): void
    {
        $this->queueEnabled('0');
        $client = $this->loginAs('admin');

        $crawler = $this->send($client, ['Paula Queue', 'Quentin Queue'], [
            'message' => "{% if beneficiary.firstname == 'Quentin' %}{{ '<i>demain</i>'|date('d/m') }}{% endif %}",
        ]);

        $this->assertSame([], $this->statuses('Hello queue'));
        $this->assertStringContainsString('Aucun message envoyé. Ce texte ne peut pas être affiché', $crawler->text());
        $this->assertCount(0, $crawler->filterXPath('//i[text()="demain"]'), 'The reason quotes the text as it is written.');
    }

    public function testAnUnfinishedTagIsExplained(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $this->send($client, ['Rachel Queue'], ['message' => 'Bonjour {{ beneficiary.firstname']);

        $this->assertSame([], $this->statuses('Hello queue'));
        $this->assertStringContainsString('Aucun message envoyé. Ce texte contient une erreur d\'écriture à la ligne', $crawler->text());
    }

    public function testTheTemplateSurroundsTheMessage(): void
    {
        $this->queueEnabled('0');
        $client = $this->loginAs('admin');
        $template = new EmailTemplate();
        $template->setName('Newsletter');
        $template->setDescription('');
        $template->setContent('<h1>{{ site_name }}</h1>{{template_content}}<p>À bientôt {{ beneficiary.firstname }}</p>');
        static::persist($template);

        $this->send($client, ['Sonia Queue'], ['template' => (string) $template->getId(), 'message' => 'Bonjour **{{ beneficiary.firstname }}**']);

        $body = static::$container->get('doctrine')->getConnection()->fetchOne("SELECT body FROM email_log WHERE subject = 'Hello queue'");
        $this->assertStringContainsString('<strong>Sonia</strong>', $body);
        $this->assertStringContainsString('<p>À bientôt Sonia</p>', $body);
        $this->assertStringNotContainsString('{{', $body);
    }

    /**
     * @param string[]             $names  first names of the recipients (members created for the test)
     * @param array<string, mixed> $fields fields of the form to change (from, subject, message, cci)
     * @param mixed                $client
     */
    private function send($client, array $names, array $fields = [])
    {
        static::$container->get('doctrine')->getConnection()->executeStatement("DELETE FROM email_log WHERE subject = 'Hello queue'");
        $to = [];
        foreach (array_values($names) as $i => $name) {
            [$first, $last] = explode(' ', $name);
            // The form validates the beneficiaries it is given: they need an address.
            $membership = MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named($first, $last)->withAddress())
                ->build()
            ;
            static::persist($membership);
            // The form finds a beneficiary from this text, as the page builds it.
            $to[$i] = static::$container->get('doctrine')->getConnection()->fetchOne(
                "SELECT CONCAT('#', m.member_number, ' ', b.firstname, ' ', b.lastname) FROM beneficiary b JOIN membership m ON m.id = b.membership_id WHERE b.id = ?",
                [$membership->getMainBeneficiary()->getId()]
            );
        }

        $crawler = $client->request('GET', '/admin/mail/');
        $token = $crawler->filterXPath('//input[@name="form[_token]"]')->attr('value');
        $from = $crawler->filterXPath('//select[@name="form[from]"]/option[normalize-space(@value) != ""]')->first()->attr('value');

        $form = $fields + [
            'from' => $from,
            'to' => $to,
            'cci' => '[]',
            'subject' => 'Hello queue',
            'message' => 'Bonjour {{ beneficiary.firstname }}',
            '_token' => $token,
        ];

        return $client->request('POST', '/admin/mail/send', ['form' => $form]);
    }

    /**
     * @return string[]
     */
    private function statuses(string $subject): array
    {
        return static::$container->get('doctrine')->getConnection()->fetchFirstColumn('SELECT status FROM email_log WHERE subject = ? ORDER BY id', [$subject]);
    }

    private function queueStatus(): MailQueueStatus
    {
        if (null === static::$container) {
            static::bootKernel();
        }

        return static::$container->get(MailQueueStatus::class);
    }

    private function queueEnabled(?string $value): void
    {
        if (null === $value) {
            unset($_ENV['MAIL_QUEUE_ENABLED'], $_SERVER['MAIL_QUEUE_ENABLED']);
            putenv('MAIL_QUEUE_ENABLED');

            return;
        }
        $_ENV['MAIL_QUEUE_ENABLED'] = $_SERVER['MAIL_QUEUE_ENABLED'] = $value;
        putenv('MAIL_QUEUE_ENABLED=' . $value);
    }
}
