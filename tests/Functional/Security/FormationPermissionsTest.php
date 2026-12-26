<?php

namespace App\Tests\Functional\Security;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The permissions of the formations, given by a formation without any former
 * role, open what the former roles opened; and nobody gives a formation, or
 * logs in as a member, with more permissions than they have.
 *
 * @internal
 */
class FormationPermissionsTest extends FunctionalTestCase
{
    private const ADDRESS = ['street1' => '1 rue de la Paix', 'street2' => '', 'zipcode' => '38000', 'city' => 'Grenoble'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheFormations(): void
    {
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'formation.view'])->getUser());
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/formations/"]'));
        $crawler = $client->request('GET', '/admin/formations/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the formations');
        $this->assertCount(0, $crawler->filterXPath('//a[@href="/admin/formations/new"]'), 'without editing');
        $client->request('GET', '/admin/formations/new');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'formation.edit'])->getUser());
        $crawler = $client->request('GET', '/admin/formations/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/formations/new"]'));
        $client->request('GET', '/admin/formations/new');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'editing');
    }

    public function testAFormationIsGivenOnlyWithAllItsPermissions(): void
    {
        $manager = $this->memberWith(['member.view', 'member.edit', 'formation.assign'])->getUser();
        $given = $this->formation(['member.view']);
        $notGiven = $this->formation(['member.view', 'code.edit']);
        $member = $this->memberWith([]);
        $member->addFormation($notGiven);
        static::persist($member);
        $edit = '/beneficiary/' . $member->getId() . '/edit';

        $client = static::createAuthenticatedClient($manager);
        $crawler = $client->request('GET', $edit);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(0, $crawler->filterXPath('//select[contains(@name, "[formations]")]/option[@value="' . $given->getId() . '"][@disabled]'));
        $this->assertCount(1, $crawler->filterXPath('//select[contains(@name, "[formations]")]/option[@value="' . $notGiven->getId() . '"][@disabled]'));

        // the browser does not send the disabled formation: it stays
        $values = $crawler->filterXPath('//input[@value="Modifier"]')->form()->getPhpValues();
        $name = array_key_first($values);
        $values[$name]['formations'] = [(string) $given->getId()];
        $values[$name]['address'] = self::ADDRESS;
        $client->request('POST', $edit, $values);
        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertEqualsCanonicalizing([$given->getId(), $notGiven->getId()], $this->formationIds($member));

        // a formation that cannot be given is not added
        $other = $this->memberWith([]);
        $edit = '/beneficiary/' . $other->getId() . '/edit';
        $values = $client->request('GET', $edit)->filterXPath('//input[@value="Modifier"]')->form()->getPhpValues();
        $values[$name]['formations'] = [(string) $given->getId(), (string) $notGiven->getId()];
        $values[$name]['address'] = self::ADDRESS;
        $client->request('POST', $edit, $values);
        $this->assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertSame([$given->getId()], $this->formationIds($other));
    }

    public function testLoggingInAsAMemberNeedsAllTheirPermissions(): void
    {
        $admin = $this->memberWith(['admin.access', 'member.view', 'member.impersonate'])->getUser();
        $member = $this->memberWith(['member.view']);
        $moreRights = $this->memberWith(['member.view', 'code.edit']);

        $client = static::createAuthenticatedClient($admin);
        $crawler = $client->request('GET', '/member/' . $member->getMembership()->getMemberNumber() . '/show');
        $this->assertCount(1, $crawler->filterXPath('//a[contains(@href, "_login_as=' . $member->getUser()->getUsername() . '")]'));
        $crawler = $client->request('GET', '/member/' . $moreRights->getMembership()->getMemberNumber() . '/show');
        $this->assertCount(0, $crawler->filterXPath('//a[contains(@href, "_login_as=")]'));

        $client->request('GET', '/?_login_as=' . $moreRights->getUser()->getUsername());
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/?_login_as=' . $member->getUser()->getUsername());
        $this->assertSame(302, $client->getResponse()->getStatusCode());
    }

    /**
     * @param string[] $permissions
     */
    private function formation(array $permissions): Formation
    {
        $formation = new Formation();
        $formation->setName('formation-' . uniqid());
        $formation->setRoles($permissions);

        return static::persist($formation);
    }

    /**
     * @param string[] $permissions
     */
    private function memberWith(array $permissions): Beneficiary
    {
        $user = UserBuilder::aUser()->build();
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->withUser($user)->build();
        if ($permissions) {
            $beneficiary->addFormation($this->formation($permissions));
        }
        static::persist(MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build());

        return $beneficiary;
    }

    /**
     * @return int[]
     */
    private function formationIds(Beneficiary $beneficiary): array
    {
        $em = static::entityManager();
        $em->clear();

        return array_map(static function (Formation $formation): int {
            return $formation->getId();
        }, $em->find(Beneficiary::class, $beneficiary->getId())->getFormations()->toArray());
    }
}
