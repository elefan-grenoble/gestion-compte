<?php

namespace App\Tests\Functional\Security;

use App\Entity\Formation;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The permissions of the events and the contents, given by a formation
 * without any former role, open what the former roles opened.
 *
 * @internal
 */
class ContentPermissionsTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheEvents(): void
    {
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'event.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/events/"]'));
        $client->request('GET', '/admin/events/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the events');
        $client->request('GET', '/admin/events/kinds/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'their kinds');
        $client->request('GET', '/admin/events/new');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'event.edit']));
        $client->request('GET', '/admin/events/new');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'creating an event');
    }

    public function testTheAnnouncementsAndTheTexts(): void
    {
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access']));
        $client->request('GET', '/process/updates/new');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/content/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'process_update.edit', 'content.edit']));
        $crawler = $client->request('GET', '/process/updates/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/process/updates/new"]'));
        $client->request('GET', '/process/updates/new');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'an announcement');
        $client->request('GET', '/content/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the texts');
    }

    public function testTheOpeningHoursAndTheSocialNetworks(): void
    {
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'opening_hours.kind.edit']));
        $client->request('GET', '/admin/openinghours/kinds/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the kinds of opening hours');
        $client->request('GET', '/admin/openinghours/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'opening_hours.edit', 'social_network.edit']));
        $client->request('GET', '/admin/openinghours/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the opening hours');
        $client->request('GET', '/admin/closingexceptions/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the closings');
        $client->request('GET', '/admin/socialnetworks/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the social networks');
        $client->request('GET', '/admin/openinghours/kinds/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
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
