<?php

namespace App\Tests\Unit\Mail;

use App\Mail\QueuedMessage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * A mail waiting in the queue is stored as JSON and rebuilt to be sent.
 *
 * @internal
 */
class QueuedMessageTest extends TestCase
{
    public function testAMailComesBackAsItWasWritten(): void
    {
        $email = (new Email())
            ->from(new Address('sender@example.org', 'La coop'))
            ->to(new Address('first@example.org', 'Éloïse Durand'), 'second@example.org')
            ->cc('copy@example.org')
            ->replyTo('reply@example.org')
            ->subject('Réunion générale — jeudi')
            ->html('<p>Bonjour « Éloïse »</p>')
            ->text('Bonjour')
        ;
        $email->getHeaders()->addIdHeader('Message-ID', 'abc123@example.org');

        $copy = QueuedMessage::decode(QueuedMessage::encode($email));

        $this->assertSame('La coop', $copy->getFrom()[0]->getName());
        $this->assertSame('sender@example.org', $copy->getFrom()[0]->getAddress());
        $this->assertSame(['first@example.org', 'second@example.org'], array_map(static function (Address $a) {
            return $a->getAddress();
        }, $copy->getTo()));
        $this->assertSame('Éloïse Durand', $copy->getTo()[0]->getName());
        $this->assertSame('copy@example.org', $copy->getCc()[0]->getAddress());
        $this->assertSame('reply@example.org', $copy->getReplyTo()[0]->getAddress());
        $this->assertSame('Réunion générale — jeudi', $copy->getSubject());
        $this->assertSame('<p>Bonjour « Éloïse »</p>', $copy->getHtmlBody());
        $this->assertSame('Bonjour', $copy->getTextBody());
        $this->assertSame('<abc123@example.org>', $copy->getHeaders()->get('Message-ID')->getBodyAsString());
    }

    /**
     * A mail may be queued by one version of PHP and sent by the next one: the
     * JSON was written by PHP 7.4.33.
     */
    public function testAMailQueuedByPhp74IsSentUnchanged(): void
    {
        $json = '{"from":[["membres@example.org","L\'Éléfàn « membres »"]],"to":[["marie@example.org","Marie Dupont"],["jean@example.org",""]],'
            . '"cc":[],"bcc":[],"replyTo":[["bureau@example.org",""]],"subject":"Ré-adhésion : 15 € & « rappel » 🐘",'
            . '"html":"<p>Bonjour,</p>\n<p>L\'épicerie t\'attend : <a href=\"https://example.org/?a=1&b=2\">ici</a> 🥕</p>",'
            . '"text":"Bonjour,\nL\'épicerie t\'attend.","messageId":"0123456789abcdef@example.org"}';

        $email = QueuedMessage::decode($json);

        $this->assertSame('L\'Éléfàn « membres »', $email->getFrom()[0]->getName());
        $this->assertSame('Ré-adhésion : 15 € & « rappel » 🐘', $email->getSubject());
        $this->assertSame("<p>Bonjour,</p>\n<p>L'épicerie t'attend : <a href=\"https://example.org/?a=1&b=2\">ici</a> 🥕</p>", $email->getHtmlBody());
        $this->assertSame("Bonjour,\nL'épicerie t'attend.", $email->getTextBody());
        $this->assertSame($json, QueuedMessage::encode($email), 'Written back the same way.');
    }

    public function testABodyGivenAsAStreamIsReadFromTheStart(): void
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, '<p>Bonjour</p>');
        // Already read, as the history does before the queue.
        rewind($stream);
        stream_get_contents($stream);

        $email = (new Email())->from('from@example.org')->to('to@example.org')->subject('S')->html($stream);
        $json = QueuedMessage::encode($email);

        $this->assertSame('<p>Bonjour</p>', QueuedMessage::decode((string) $json)->getHtmlBody());
        $this->assertSame('<p>Bonjour</p>', stream_get_contents($stream), 'Left at the start: the mail may still be sent at once.');
    }

    public function testAMailWithAttachmentsCannotWaitInTheQueue(): void
    {
        $email = (new Email())->from('a@example.org')->to('b@example.org')->subject('x')->html('y')->attach('data', 'file.txt', 'text/plain');

        $this->assertNull(QueuedMessage::encode($email));
    }

    /**
     * @dataProvider unreadableProvider
     */
    public function testAnUnreadableMailIsRefused(string $json): void
    {
        $this->expectException(\InvalidArgumentException::class);

        QueuedMessage::decode($json);
    }

    public function unreadableProvider(): array
    {
        return [
            'not json' => ['{oops'],
            'no sender' => ['{"from":[],"to":[["b@example.org",""]],"subject":"x"}'],
            'no recipient' => ['{"from":[["a@example.org",""]],"to":[],"subject":"x"}'],
        ];
    }
}
