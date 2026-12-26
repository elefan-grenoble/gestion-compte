<?php

namespace App\Tests\Functional\Security;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\Membership;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The permissions of the members, given by a formation without any former
 * role, open what the former roles opened.
 *
 * @internal
 */
class MemberPermissionsTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheListAndTheCardsOfTheMembers(): void
    {
        $other = $this->member('Odile', 'Autre');

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access']));
        $client->request('GET', '/admin/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the administration');
        $client->request('GET', '/admin/users');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/member/' . $other->getMemberNumber() . '/show');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'member.list', 'member.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@data-cy="users_link"]'));
        $client->request('GET', '/admin/users');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the list');
        $crawler = $client->request('GET', '/member/' . $other->getMemberNumber() . '/show');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the card of anyone');
        $this->assertCount(0, $crawler->filterXPath('//*[@data-cy="freeze"]'), 'without changing the status');
    }

    public function testTheStatusOfAMember(): void
    {
        $other = $this->member('Fabrice', 'Gele');
        $client = static::createAuthenticatedClient($this->memberWith(['member.view', 'member.status.edit']));

        $crawler = $client->request('GET', '/member/' . $other->getMemberNumber() . '/show');
        $freeze = $crawler->filterXPath('//*[@data-cy="freeze"]//form[substring(@action, string-length(@action) - 6) = "/freeze"]');
        $this->assertCount(1, $freeze);
        $client->submit($freeze->form());

        $this->assertTrue($client->getResponse()->isRedirect());
        static::entityManager()->clear();
        $this->assertTrue(static::entityManager()->find(Membership::class, $other->getId())->isFrozen());
    }

    public function testTheBeneficiariesOfAMember(): void
    {
        $other = $this->member('Edouard', 'Modifie');
        $edit = '/beneficiary/' . $other->getMainBeneficiary()->getId() . '/edit';

        $client = static::createAuthenticatedClient($this->memberWith(['member.view']));
        $client->request('GET', $edit);
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['member.view', 'member.edit']));
        $crawler = $client->request('GET', $edit);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(0, $crawler->filterXPath('//*[@name="beneficiary[flying]"]'), 'without changing the status');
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

    private function member(string $firstname, string $lastname): Membership
    {
        /** @var Beneficiary $beneficiary */
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname)->build();
        $membership = MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build();
        static::persist($membership);

        return $membership;
    }
}
