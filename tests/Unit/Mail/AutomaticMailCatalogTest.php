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
            foreach ([$mail->getLabel(), $mail->getWhen(), $mail->getRecipient()] as $text) {
                $this->assertNotSame('', trim($text), $code);
            }
            // A mail disabled by default may wait for the admin to write its subject.
            if ($mail->isEnabledByDefault()) {
                $this->assertNotSame('', trim($mail->getSubject()), $code);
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

    /**
     * The code that sends a mail goes through AutomaticMailer with the code
     * of the catalog: otherwise the settings of the admin would not apply.
     */
    public function testEachMailIsSentUnderItsCode(): void
    {
        foreach ((new AutomaticMailCatalog())->all() as $code => $mail) {
            $class = explode('::', $mail->getSentBy())[0];
            $source = (string) file_get_contents((string) (new \ReflectionClass($class))->getFileName());
            $this->assertStringContainsString("'" . $code . "'", $source, sprintf('%s must send the mail with AutomaticMailer under the code "%s".', $class, $code));
            $this->assertStringContainsString('automaticMailer->send(', $source, $class);
        }
    }

    public function testTheMandatoryMailsAreTheOnesAMemberCannotDoWithout(): void
    {
        $mandatory = array_keys(array_filter((new AutomaticMailCatalog())->all(), static function ($mail): bool {
            return $mail->isMandatory();
        }));

        $this->assertEqualsCanonicalizing(['welcome', 'password-reset', 'helloasso-unknown-payer', 'code-new'], $mandatory);
    }
}
