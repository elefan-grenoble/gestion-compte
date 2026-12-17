<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * Members, formations and permissions link to each other: a member to their
 * formations, a formation to its permissions, a permission to its formations.
 *
 * @internal
 */
class PermissionNavigationTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testAFormationLinksToItsPermissionsAndAPermissionToItsFormations(): void
    {
        $formation = $this->formation(['mail.send', 'ROLE_USER_VIEWER']);
        $client = $this->loginAs('admin');
        $show = '/admin/formations/' . $formation->getId();

        $crawler = $client->request('GET', '/admin/formations/');
        $this->assertCount(0, $crawler->filterXPath('//a[contains(@href, "/admin/permissions/")]'), 'the list leaves the permissions out');
        $crawler = $client->click($crawler->filterXPath('//a[@href="' . $show . '"]')->link());

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//a[@href="' . $show . '/edit" and normalize-space()="editModifier"]'), 'a button to change it');
        $link = $crawler->filterXPath('//a[@href="/admin/permissions/#permission_mail_send"]');
        $this->assertSame('Envoyer un mail', trim($link->text()), 'the permission by its name');
        $this->assertCount(1, $crawler->filterXPath('//div[contains(@class, "chip") and normalize-space()="ROLE_USER_VIEWER"]'), 'a former role as it is');

        $crawler = $client->click($link->link());

        $this->assertCount(1, $crawler->filterXPath('//tr[@id="permission_mail_send"]//a[@href="' . $show . '" and normalize-space()="' . $formation->getName() . '"]'));
    }

    public function testTheEditPageShowsThePermissionsAndGoesBackToTheFormation(): void
    {
        $formation = $this->formation(['mail.send']);
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/formations/' . $formation->getId() . '/edit');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/permissions/#permission_mail_send"]'));

        $client->submit($crawler->filterXPath('//button[contains(., "Enregistrer")]')->form());
        $this->assertTrue($client->getResponse()->isRedirect('/admin/formations/' . $formation->getId()));
    }

    public function testAMemberLinksToTheirFormationsAndShowsTheRolesOfTheirAccountOnly(): void
    {
        $formation = $this->formation(['mail.send']);
        $beneficiary = $this->member('Gilles', 'Navformation', $formation, UserBuilder::aUser()->withRoles('ROLE_FINANCE_MANAGER')->build());
        $client = $this->loginAs('admin');
        $link = '//a[@href="/admin/formations/' . $formation->getId() . '" and normalize-space()="' . $formation->getName() . '"]';

        $crawler = $client->request('GET', '/member/' . $beneficiary->getMembership()->getMemberNumber() . '/show');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath($link), 'on the card of the member');
        $roles = $crawler->filterXPath('//*[@data-cy="user_roles_container"]//*[contains(@class, "chip")]');
        $this->assertSame(['ROLE_FINANCE_MANAGER'], $roles->each(function ($chip) {
            return trim($chip->text());
        }), 'not ROLE_USER nor what the formations give');

        $crawler = $client->request('GET', '/admin/users?formation=' . $formation->getId());
        $this->assertCount(1, $crawler->filterXPath($link), 'in the list of members');
    }

    public function testThePermissionToSeeTheFormationsDoesNotChangeThem(): void
    {
        $formation = $this->formation(['ROLE_ADMIN_PANEL', 'formation.view', 'permission.view']);
        $user = UserBuilder::aUser()->build();
        $this->member('Hélène', 'Lectrice', $formation, $user);
        $client = static::createAuthenticatedClient($user);
        $show = '/admin/formations/' . $formation->getId();

        $crawler = $client->request('GET', '/admin/formations/');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(0, $crawler->filterXPath('//a[contains(@href, "/new")]'), 'no button to add one');

        $crawler = $client->request('GET', $show);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/permissions/#permission_formation_view"]'), 'its permissions');
        $this->assertCount(0, $crawler->filterXPath('//a[contains(@href, "/edit")]'), 'no button to change it');

        $client->request('GET', $show . '/edit');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/admin/formations/new');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * @param string[] $roles
     */
    private function formation(array $roles): Formation
    {
        $formation = new Formation();
        $formation->setName('formation-' . uniqid());
        $formation->setRoles($roles);
        static::persist($formation);

        return $formation;
    }

    private function member(string $firstname, string $lastname, Formation $formation, $user = null): Beneficiary
    {
        $builder = BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname);
        $beneficiary = ($user ? $builder->withUser($user) : $builder)->build();
        $beneficiary->addFormation($formation);
        static::persist(MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build());

        return $beneficiary;
    }
}
