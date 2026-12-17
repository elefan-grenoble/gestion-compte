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

        $crawler = $client->request('GET', '/admin/formations/');

        $row = $crawler->filterXPath('//tr[@id="formation_' . $formation->getId() . '"]');
        $link = $row->filterXPath('.//a[@href="/admin/permissions/#permission_mail_send"]');
        $this->assertSame('Envoyer un mail', trim($link->text()), 'the permission by its name');
        $this->assertCount(1, $row->filterXPath('.//div[contains(@class, "chip") and normalize-space()="ROLE_USER_VIEWER"]'), 'a former role as it is');

        $crawler = $client->click($link->link());

        $this->assertCount(1, $crawler->filterXPath('//tr[@id="permission_mail_send"]//a[@href="/admin/formations/#formation_' . $formation->getId() . '" and normalize-space()="' . $formation->getName() . '"]'));
    }

    public function testAMemberLinksToTheirFormations(): void
    {
        $formation = $this->formation(['mail.send']);
        $beneficiary = $this->member('Gilles', 'Navformation', $formation, UserBuilder::aUser()->build());
        $client = $this->loginAs('admin');
        $link = '//a[@href="/admin/formations/#formation_' . $formation->getId() . '" and normalize-space()="' . $formation->getName() . '"]';

        $crawler = $client->request('GET', '/member/' . $beneficiary->getMembership()->getMemberNumber() . '/show');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath($link), 'on the card of the member');
        $this->assertCount(1, $crawler->filterXPath('//*[@data-cy="user_roles_container"]//a[@href="/admin/permissions/#permission_mail_send" and normalize-space()="Envoyer un mail"]'), 'and their permissions');

        $crawler = $client->request('GET', '/admin/users?formation=' . $formation->getId());
        $this->assertCount(1, $crawler->filterXPath($link), 'in the list of members');
    }

    public function testThePermissionToSeeTheFormationsOpensTheirListOnly(): void
    {
        $formation = $this->formation(['ROLE_ADMIN_PANEL', 'formation.view']);
        $user = UserBuilder::aUser()->build();
        $this->member('Hélène', 'Lectrice', $formation, $user);
        $client = static::createAuthenticatedClient($user);

        $crawler = $client->request('GET', '/admin/formations/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(0, $crawler->filterXPath('//a[contains(@href, "/edit") or contains(@href, "/new")]'), 'no button to change them');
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
