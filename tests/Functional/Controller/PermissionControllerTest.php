<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Formation;
use App\Entity\Membership;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The list of permissions: who has each one, and by which formations,
 * given by a permission code or by a former role (ROLE_…).
 *
 * @internal
 */
class PermissionControllerTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testEachPermissionTellsItsMembersAndItsFormations(): void
    {
        $byRole = $this->formation(['ROLE_USER_MANAGER']);
        $byCode = $this->formation(['mail.send']);
        static::persist(
            $this->membership('Alice', 'Permlien', $byRole),
            $this->membership('Bruno', 'Permlien', $byCode),
            $this->membership('Chloé', 'Permlien')
        );
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/permissions/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//h5[normalize-space()="Mails"]'));
        $row = $crawler->filterXPath('//tr[@id="permission_mail_send"]');
        $this->assertStringContainsString('Envoyer un mail', $row->text());
        // the formation giving the code, and the one giving it by a former role, told apart
        $this->assertCount(1, $row->filterXPath('.//div[contains(@class, "chip") and not(@title) and normalize-space()="' . $byCode->getName() . '"]'));
        $this->assertCount(1, $row->filterXPath('.//div[contains(@class, "chip") and @title="ROLE_USER_MANAGER" and normalize-space()="' . $byRole->getName() . '"]'));
        // a permission given by none of the two formations
        $this->assertCount(0, $crawler->filterXPath('//tr[@id="permission_code_edit"]//div[normalize-space()="' . $byCode->getName() . '"]'));

        // the pseudo-formations: "Membre" counts every member, linked to the whole list
        $this->assertCount(1, $crawler->filterXPath('//tr[@id="permission_widget_view"]//div[contains(@class, "pseudo-formation") and normalize-space()="Public"]'));
        $everyone = $crawler->filterXPath('//tr[@id="permission_period_view"]');
        $this->assertSame(['Membre'], $everyone->filterXPath('.//div[contains(@class, "chip")]')->each(static function ($chip): string {
            return trim($chip->text());
        }));
        $this->assertCount(1, $everyone->filterXPath('.//a[@href="/admin/users"]'));

        // the code: "En créneau", besides the formations
        $this->assertCount(1, $crawler->filterXPath('//tr[@id="permission_code_view"]//div[contains(@class, "chip") and normalize-space()="En créneau"]'));

        $link = $row->filterXPath('.//a[contains(@href, "/admin/users")]');
        $this->assertCount(1, $link);
        $crawler = $client->click($link->link());

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $list = $crawler->filterXPath('//table')->text();
        $this->assertStringContainsStringIgnoringCase('Alice', $list);
        $this->assertStringContainsStringIgnoringCase('Bruno', $list);
        $this->assertStringNotContainsStringIgnoringCase('Chloé', $list);
    }

    public function testAMemberSeesThePageThroughThePermissionOfAFormation(): void
    {
        // ROLE_ADMIN_PANEL still opens /admin/ (access_control), until the checks move to the permissions
        $formation = $this->formation(['ROLE_ADMIN_PANEL', 'permission.view']);
        $user = UserBuilder::aUser()->build();
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->named('Denis', 'Permvoit')->withUser($user)->build();
        $beneficiary->addFormation($formation);
        static::persist(MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build());

        $client = static::createAuthenticatedClient($user);
        $client->request('GET', '/admin/permissions/');
        $this->assertSame(200, $client->getResponse()->getStatusCode());

        $client->request('GET', '/admin/formations/');
        $this->assertSame(403, $client->getResponse()->getStatusCode(), 'the permission opens this page only');
    }

    public function testTheAdminPanelLinksToThePage(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/');

        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/permissions/"]'));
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

    private function membership(string $firstname, string $lastname, ?Formation $formation = null): Membership
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname)->build();
        if ($formation) {
            $beneficiary->addFormation($formation);
        }

        return MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build();
    }
}
