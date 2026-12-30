<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Client;
use App\Entity\Service;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\UserBuilder;

/**
 * Creating an OAuth client from the administration screen, the only way to
 * register an application that signs members in.
 *
 * @internal
 */
class ClientControllerTest extends FunctionalTestCase
{
    public function testAnAdminWhoIsNotSuperAdminCannotCreateAClient(): void
    {
        $admin = static::persist(
            UserBuilder::aUser()->withUsername('bureau')->withEmail('bureau@example.test')->withRoles('ROLE_ADMIN')->build()
        );

        $client = static::createAuthenticatedClient($admin);
        $client->request('GET', '/admin/clients/new');

        $this->assertSame(403, $client->getResponse()->getStatusCode(), 'As for the list, the edition and the deletion of the clients');
    }

    public function testASuperAdminCreatesAClientForAService(): void
    {
        $admin = static::persist(
            UserBuilder::aUser()->withUsername('root')->withEmail('root@example.test')->withRoles('ROLE_SUPER_ADMIN')->build()
        );
        $service = new Service();
        $service->setName('Messagerie');
        $service->setDescription('Messagerie instantanée');
        $service->setIcon('chat');
        $service->setSlug('messagerie');
        static::persist($service);
        $redirectUris = [
            'https://discussion.example.test/signup/gitlab/complete',
            'https://discussion.example.test/login/gitlab/complete',
        ];

        $client = static::createAuthenticatedClient($admin);
        $crawler = $client->request('GET', '/admin/clients/new');
        $this->assertSame(200, $client->getResponse()->getStatusCode());

        $form = $crawler->selectButton('Créer')->form();
        $form['client[urls]'] = implode(',', $redirectUris);
        $form['client[grant_types]'] = ['authorization_code', 'refresh_token'];
        $form['client[service]'] = (string) $service->getId();
        $client->submit($form);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/clients/'), 'Status ' . $client->getResponse()->getStatusCode());

        $created = static::entityManager()->getRepository(Client::class)->findOneBy(['service' => $service]);
        $this->assertInstanceOf(Client::class, $created);
        $this->assertSame($redirectUris, $created->getRedirectUris());
        $this->assertSame(['authorization_code', 'refresh_token'], $created->getAllowedGrantTypes());
        $this->assertNotEmpty($created->getSecret());

        // The list shows the identifier and the secret to copy into the application
        $crawler = $client->followRedirect();
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, $crawler->filterXPath('//input[@value="' . $created->getPublicId() . '"]'));
        $this->assertCount(1, $crawler->filterXPath('//input[@value="' . $created->getSecret() . '"]'));
    }
}
