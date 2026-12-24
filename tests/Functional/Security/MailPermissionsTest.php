<?php

namespace App\Tests\Functional\Security;

use App\Entity\EmailTemplate;
use App\Entity\Formation;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The permissions of the mails, given by a formation without any former
 * role, open what the former roles opened.
 *
 * @internal
 */
class MailPermissionsTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testWritingAndTheHistory(): void
    {
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'member.list']));
        $crawler = $client->request('GET', '/admin/users');
        $this->assertCount(0, $crawler->filterXPath('//button[@name="form[mail]"]'), 'without writing');
        $this->assertCount(0, $crawler->filterXPath('//button[@name="form[csv]"]'), 'without exporting');
        $client->request('GET', '/admin/mail/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/admin/mails/historique/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'member.list', 'mail.send', 'member.export']));
        $crawler = $client->request('GET', '/admin/users');
        $this->assertCount(1, $crawler->filterXPath('//button[@name="form[mail]"]'));
        $this->assertCount(1, $crawler->filterXPath('//button[@name="form[csv]"]'));
        $client->request('GET', '/admin/mail/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'writing');

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'mail.history.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/mails/historique/"]'));
        $client->request('GET', '/admin/mails/historique/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the history');
    }

    public function testTheTemplates(): void
    {
        $template = new EmailTemplate();
        $template->setName('modele-' . uniqid());
        $template->setContent('Bonjour {{template_content}}');
        $template->setDescription('Un modèle');
        static::persist($template);
        $edit = '/emailTemplate/' . $template->getId() . '/edit';

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'mail.template.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/emailTemplate/"]'));
        $crawler = $client->request('GET', '/emailTemplate/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the templates');
        $this->assertCount(0, $crawler->filterXPath('//a[@href="' . $edit . '"]'), 'without editing');
        $this->assertCount(0, $crawler->filterXPath('//a[@href="/emailTemplate/new"]'), 'without creating');
        $client->request('GET', $edit);
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/emailTemplate/new');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'mail.template.create', 'mail.template.edit']));
        $crawler = $client->request('GET', '/emailTemplate/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="' . $edit . '"]'));
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/emailTemplate/new"]'));
        $client->request('GET', $edit);
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'editing');
        $client->request('GET', '/emailTemplate/new');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'creating');
    }

    /**
     * @param string[] $permissions
     */
    private function memberWith(array $permissions): User
    {
        $formation = new Formation();
        $formation->setName('formation-' . uniqid());
        $formation->setRoles($permissions);
        static::persist($formation);
        $user = UserBuilder::aUser()->build();
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->withUser($user)->build();
        $beneficiary->addFormation($formation);
        static::persist(MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build());

        return $user;
    }
}
