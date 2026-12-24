<?php

namespace App\Tests\Unit\Mail;

use App\Mail\AutomaticMail;
use App\Mail\AutomaticMailCatalog;
use PHPUnit\Framework\TestCase;

/**
 * The description of the automatic mails stays complete.
 *
 * @internal
 */
class AutomaticMailCatalogTest extends TestCase
{
    public function testEveryMailTemplateIsDescribedOnce(): void
    {
        $templates = array_map(static function (string $path) {
            return 'emails/' . basename($path);
        }, glob(__DIR__ . '/../../../templates/emails/*.twig'));

        $described = array_map(static function (AutomaticMail $mail) {
            return $mail->getTemplate();
        }, array_values((new AutomaticMailCatalog())->all()));

        sort($templates);
        sort($described);
        $this->assertSame($templates, $described, 'A mail template under templates/emails/ has to be described in AutomaticMailCatalog (and only once).');
    }

    public function testEveryMailIsComplete(): void
    {
        $catalog = new AutomaticMailCatalog();
        $senders = [AutomaticMail::SENDER_MEMBER, AutomaticMail::SENDER_SHIFT, AutomaticMail::SENDER_TRANSACTIONAL];

        foreach ($catalog->all() as $code => $mail) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $code);
            $this->assertContains($mail->getCategory(), AutomaticMailCatalog::CATEGORIES, $code);
            $this->assertContains($mail->getSender(), $senders, $code);
            foreach ([$mail->getLabel(), $mail->getWhen(), $mail->getRecipient(), $mail->getSubject()] as $text) {
                $this->assertNotSame('', trim($text), $code);
            }
            $this->assertNotEmpty($mail->getVariables(), $code);
            $this->assertTrue(method_exists(...explode('::', $mail->getSentBy())), $code . ': ' . $mail->getSentBy() . ' does not exist.');
        }
    }

    public function testTheMailsAreGroupedInTheOrderOfTheCategories(): void
    {
        $catalog = new AutomaticMailCatalog();

        $this->assertSame(
            array_values(array_intersect(AutomaticMailCatalog::CATEGORIES, array_keys($catalog->byCategory()))),
            array_keys($catalog->byCategory())
        );
        $this->assertSame(count($catalog->all()), array_sum(array_map('count', $catalog->byCategory())));
        $this->assertNull($catalog->find('nope'));
    }
}
