<?php

namespace App\Tests\Functional\Security;

use App\Entity\Formation;
use App\Entity\HelloassoPayment;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The permissions of the finances, given by a formation without any former
 * role, open what the former roles opened.
 *
 * @internal
 */
class FinancePermissionsTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheRegistrations(): void
    {
        // entered after those of the fixtures, maybe in the same second: the list shows the 25 latest entered
        $membership = MembershipBuilder::aMembership()->registeredOn(new \DateTime())->build();
        $membership->getLastRegistration()->setCreatedAt(new \DateTime('+1 minute'));
        static::persist($membership);
        $edit = '/registrations/' . $membership->getLastRegistration()->getId() . '/edit';

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'registration.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/registrations/"]'));
        $this->assertCount(0, $crawler->filterXPath('//a[@href="/helloasso/payments"]'));
        $crawler = $client->request('GET', '/registrations/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the registrations');
        $this->assertCount(0, $crawler->filterXPath('//a[@href="' . $edit . '"]'), 'without editing');
        $client->request('GET', $edit);
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/helloasso/payments');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'registration.edit']));
        $crawler = $client->request('GET', '/registrations/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="' . $edit . '"]'));
        $client->request('GET', $edit);
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'editing');
    }

    public function testTheHelloassoPayments(): void
    {
        $payment = new HelloassoPayment();
        $payment->setPaymentId(random_int(1, 1000000000));
        $payment->setDate(new \DateTime());
        $payment->setAmount(10.0);
        $payment->setEmail('payer-' . uniqid() . '@example.org');
        $payment->setPayerFirstName('Paula');
        $payment->setPayerLastName('Payer');
        $payment->setStatus('Authorized');
        $payment->setCampaignId(1);
        static::persist($payment);
        $edit = '/helloasso/payment/' . $payment->getId() . '/edit';

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'helloasso.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/helloasso/payments"]'));
        $this->assertCount(0, $crawler->filterXPath('//a[@href="/registrations/"]'));
        $crawler = $client->request('GET', '/helloasso/payments');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the payments');
        $this->assertCount(0, $crawler->filterXPath('//a[@data-source="' . $edit . '"]'), 'without editing');
        $client->request('GET', $edit);
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/registrations/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'helloasso.edit']));
        $crawler = $client->request('GET', '/helloasso/payments');
        $this->assertCount(1, $crawler->filterXPath('//a[@data-source="' . $edit . '"]'));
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
