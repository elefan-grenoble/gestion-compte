<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Formation;
use App\Entity\Membership;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;

/**
 * In the list of formations, the number of members links to the page "Membres"
 * filtered on the formation.
 *
 * @internal
 */
class FormationControllerMembersLinkTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheNumberOfMembersLinksToTheMembersWithTheFormation(): void
    {
        $formation = new Formation();
        $formation->setName('formation-' . uniqid());
        static::persist($formation);
        static::persist(
            $this->membership('Alice', 'Formelien', $formation),
            $this->membership('Bruno', 'Formelien', $formation, true),
            $this->membership('Chloé', 'Formelien')
        );
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/formations/');

        $link = $crawler->filterXPath('//tr[@id="formation_' . $formation->getId() . '"]//a[contains(@href, "/admin/users")]');
        $this->assertCount(1, $link);
        $this->assertSame('2', trim($link->text()));

        $crawler = $client->click($link->link());

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $list = $crawler->filterXPath('//table')->text();
        $this->assertStringContainsStringIgnoringCase('Alice', $list);
        $this->assertStringContainsStringIgnoringCase('Bruno', $list, 'a closed membership is listed too, as it is counted');
        $this->assertStringNotContainsStringIgnoringCase('Chloé', $list);
        // the filters show the formation, so that the pages and the other filters keep it
        $this->assertCount(1, $crawler->filterXPath('//select[@name="form[formations][]"]/option[@selected and @value="' . $formation->getId() . '"]'));
    }

    public function testAnUnknownFormationKeepsTheDefaultFilters(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/users?formation=999999');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//select[@name="form[withdrawn]"]/option[@selected and @value="1"]'), 'only the open memberships');
        $this->assertCount(0, $crawler->filterXPath('//select[@name="form[formations][]"]/option[@selected]'));
    }

    private function membership(string $firstname, string $lastname, ?Formation $formation = null, bool $withdrawn = false): Membership
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname)->build();
        if ($formation) {
            $beneficiary->addFormation($formation);
        }

        return MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->withdrawn($withdrawn)->build();
    }
}
