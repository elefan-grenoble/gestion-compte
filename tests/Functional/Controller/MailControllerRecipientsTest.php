<?php

namespace App\Tests\Functional\Controller;

use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;

/**
 * Two pages share the filters of the members: "Membres" (/admin/users) lists
 * and exports them, "Envoyer un mail" (/admin/mail/) writes a mail to them.
 *
 * @internal
 */
class MailControllerRecipientsTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheAdminPanelLinksToBothPages(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/');

        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/users"]'));
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/mail/"]'));
    }

    public function testTheMembersPageFiltersAndExportsButSendsNoMail(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/users');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->selectButton('Filtrer'));
        $this->assertCount(1, $crawler->selectButton('Export CSV'));
        $this->assertCount(0, $crawler->selectButton('Envoyer un mail'));
        $this->assertCount(1, $crawler->filterXPath('//h5[normalize-space()="Actions"]'));
    }

    public function testTheMailPageHasTheFiltersAndOnlyTheMailButton(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/mail/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->selectButton('Envoyer un mail'));
        $this->assertCount(0, $crawler->selectButton('Filtrer'));
        $this->assertCount(0, $crawler->selectButton('Export CSV'));
        // the same filters as the page "Membres"
        foreach (['withdrawn', 'lastname', 'formations', 'compteurgt'] as $filter) {
            $this->assertCount(1, $crawler->filterXPath('//*[@name="form[' . $filter . ']" or @name="form[' . $filter . '][]"]'), $filter);
        }
        $this->assertCount(0, $crawler->filterXPath('//table'), 'no list of members');
        $this->assertCount(0, $crawler->filterXPath('//h5[normalize-space()="Actions"]'), 'no "Actions" heading above the single button');
    }

    public function testTheFiltersOfTheMailPageChooseTheRecipients(): void
    {
        static::persist(
            MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Alice', 'Filtremail'))->build(),
            MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Bruno', 'Filtremail'))->build(),
            MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Chloé', 'Autrenom'))->build()
        );
        $client = $this->loginAs('admin');
        $form = $client->request('GET', '/admin/mail/')->selectButton('Envoyer un mail')->form();
        $form['form[lastname]'] = 'Filtremail';

        $crawler = $client->submit($form);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringEndsWith('/admin/mail/ecrire', $client->getRequest()->getUri());
        $this->assertCount(1, $crawler->filterXPath('//form[@action="/admin/mail/send"]'));
        $recipients = $crawler->filterXPath('//input[starts-with(@name, "form[to][")]')->each(static function ($input): string {
            return (string) $input->attr('value');
        });
        $this->assertCount(2, $recipients, implode(', ', $recipients));
        $this->assertStringContainsStringIgnoringCase('Alice Filtremail', implode(', ', $recipients));
        $this->assertStringContainsStringIgnoringCase('Bruno Filtremail', implode(', ', $recipients));
    }

    public function testTheMailCanStillBeWrittenWithoutFilters(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/mail/ecrire');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//form[@action="/admin/mail/send"]'));
    }
}
