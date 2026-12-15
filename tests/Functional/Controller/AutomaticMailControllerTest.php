<?php

namespace App\Tests\Functional\Controller;

use App\Mail\AutomaticMailCatalog;
use App\Tests\Functional\FunctionalTestCase;

/**
 * The admin page that describes the automatic mails (read only).
 *
 * @internal
 */
class AutomaticMailControllerTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheListShowsEveryMailByCategory(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/mails/automatiques/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $text = $crawler->filterXPath('//main')->count() ? $crawler->filterXPath('//main')->text() : $crawler->text();
        foreach ((new AutomaticMailCatalog())->all() as $mail) {
            $this->assertStringContainsString($mail->getLabel(), $text);
        }
        $this->assertSame(count(AutomaticMailCatalog::CATEGORIES), $crawler->filterXPath('//h5')->count());
    }

    /**
     * @dataProvider codes
     */
    public function testEachMailIsDescribedAndPreviewed(string $code): void
    {
        $client = $this->loginAs('admin');
        $mail = (new AutomaticMailCatalog())->find($code);

        $crawler = $client->request('GET', '/admin/mails/automatiques/' . $code);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString($mail->getSubject(), $crawler->text());
        $this->assertSame(0, $crawler->filterXPath('//p[contains(@class, "red-text")]')->count(), 'The preview failed: ' . $crawler->filterXPath('//p[contains(@class, "red-text")]')->text(''));
        $preview = $crawler->filterXPath('//iframe')->attr('srcdoc');
        $this->assertNotEmpty(trim(strip_tags((string) $preview)));
    }

    /**
     * @return array<string, array{string}>
     */
    public function codes(): array
    {
        $codes = [];
        foreach (array_keys((new AutomaticMailCatalog())->all()) as $code) {
            $codes[$code] = [$code];
        }

        return $codes;
    }

    public function testTheShiftReminderPreviewUsesTheTextOfTheCoop(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/mails/automatiques/shift-reminder');

        $this->assertStringContainsString('Camille', (string) $crawler->filterXPath('//iframe')->attr('srcdoc'));
    }

    public function testAnUnknownMailIsNotFound(): void
    {
        $client = $this->loginAs('admin');

        $client->request('GET', '/admin/mails/automatiques/nope');

        $this->assertSame(404, $client->getResponse()->getStatusCode());
    }
}
