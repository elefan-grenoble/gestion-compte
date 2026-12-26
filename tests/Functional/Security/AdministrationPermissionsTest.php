<?php

namespace App\Tests\Functional\Security;

use App\Entity\Code;
use App\Entity\Commission;
use App\Entity\Formation;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The permissions of the administration, given by a formation without any
 * former role, open what the former roles opened.
 *
 * @internal
 */
class AdministrationPermissionsTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheCodes(): void
    {
        $code = new Code();
        $code->setValue('1234');
        $code->setClosed(false);
        $code->setRegistrar(static::persist(UserBuilder::aUser()->build()));
        static::persist($code);

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(0, $crawler->filterXPath('//a[@href="/codes/"]'));
        $client->request('GET', '/codes/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'code.edit']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/codes/"]'));
        $client->request('GET', '/codes/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the codes');
    }

    public function testTheCommissions(): void
    {
        $commission = new Commission();
        $commission->setName('commission-' . uniqid());
        $commission->setDescription('Une commission');
        $commission->setEmail('commission@example.org');
        static::persist($commission);
        $edit = '/commissions/' . $commission->getId() . '/edit';

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'commission.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/commissions/"]'));
        $client->request('GET', '/commissions/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the commissions');
        $client->request('GET', $edit);
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'commission.edit']));
        $client->request('GET', $edit);
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'editing');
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
