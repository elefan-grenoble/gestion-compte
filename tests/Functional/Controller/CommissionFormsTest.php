<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Commission;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The commissions back-office: the form (creation by a super admin, edition
 * by an admin or an owner of the commission), the members added and removed
 * by an owner (page and JSON answers), deletion.
 *
 * @internal
 */
class CommissionFormsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    public function testASuperAdminCreatesACommission(): void
    {
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_SUPER_ADMIN'));

        $this->postCommission($client, '/commissions/new', ['name' => 'Gardening', 'description' => 'Tends the beds', 'email' => 'garden@example.test', 'next_meeting_desc' => '']);

        $commission = static::entityManager()->getRepository(Commission::class)->findOneBy(['name' => 'Gardening']);
        $this->assertNotNull($commission, 'The commission must be stored: ' . static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertSame('garden@example.test', $commission->getEmail());
        $this->assertNull($commission->getNextMeetingDate(), 'The meeting date is optional.');
        $this->assertTrue($client->getResponse()->isRedirect('/commissions/' . $commission->getId() . '/edit'));
        $this->assertSame(['La nouvelle commission a bien été créée !'], static::flashTexts($client, 'success'));
    }

    /**
     * @dataProvider provideCommissionsThatAreRefused
     */
    public function testACommissionWithoutNameOrWithABadEmailIsRefused(array $fields): void
    {
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_SUPER_ADMIN'));

        $this->postCommission($client, '/commissions/new', $fields);

        $this->assertSame(0, static::entityManager()->getRepository(Commission::class)->count([]));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function provideCommissionsThatAreRefused(): iterable
    {
        yield 'no name' => [['name' => '', 'description' => 'd', 'email' => 'a@example.test']];

        yield 'no email' => [['name' => 'n', 'description' => 'd', 'email' => '']];

        yield 'not an email' => [['name' => 'n', 'description' => 'd', 'email' => 'not-an-email']];
    }

    public function testASuperAdminEditsTheNameTheEmailAndTheNextMeeting(): void
    {
        $commission = $this->aCommission('Old name');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_SUPER_ADMIN'));

        $this->postCommission($client, '/commissions/' . $commission->getId() . '/edit', [
            'name' => 'New name',
            'description' => 'Changed',
            'email' => 'new@example.test',
            'next_meeting_date' => ['date' => '2031-03-04', 'time' => '18:30'],
            'next_meeting_desc' => 'Monthly',
        ]);

        $this->assertTrue($client->getResponse()->isRedirect('/commissions/'), static::pageMessages((string) $client->getResponse()->getContent()));
        $edited = static::reloaded($commission);
        $this->assertSame('New name', $edited->getName());
        $this->assertSame('new@example.test', $edited->getEmail());
        $this->assertSame('2031-03-04 18:30', $edited->getNextMeetingDate()->format('Y-m-d H:i'));
        $this->assertSame('Monthly', $edited->getNextMeetingDesc());
    }

    public function testAnAdminEditsTheCommissionAndStaysOnThePage(): void
    {
        $commission = $this->aCommission('Kept name');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->postCommission($client, '/commissions/' . $commission->getId() . '/edit', ['name' => 'Kept name', 'description' => 'Admin text', 'email' => 'admin@example.test']);

        $edited = static::reloaded($commission);
        $this->assertSame('Admin text', $edited->getDescription());
        $this->assertSame('admin@example.test', $edited->getEmail());
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'Only a super admin is sent back to the list.');
        static::assertResponseHas($client, 'La commission a bien été éditée !');
    }

    public function testAnAdminReplacesTheOwnerOfACommission(): void
    {
        $commission = $this->aCommission('Team');
        $former = $this->anOwnerOf($commission)->getBeneficiary();
        $next = static::aMembership()->getMainBeneficiary();
        $next->addCommission(static::entityManager()->find(Commission::class, $commission->getId()));
        static::persist($next);
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->postCommission($client, '/commissions/' . $commission->getId() . '/edit', ['name' => 'Team', 'description' => 'd', 'email' => 'team@example.test', 'owners' => [$next->getId()]]);

        $this->assertSame($commission->getId(), static::reloaded($next)->getOwn()->getId());
        $this->assertNull(static::reloaded($former)->getOwn(), 'The former owner stays a simple member.');
        $this->assertTrue($this->isInCommission($former, $commission));
    }

    public function testAUserManagerCannotEditACommission(): void
    {
        $commission = $this->aCommission('Closed shop');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_MANAGER'));

        $this->postCommission($client, '/commissions/' . $commission->getId() . '/edit', ['description' => 'Tampered', 'email' => 'tampered@example.test']);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertSame('commission@example.test', static::reloaded($commission)->getEmail());
    }

    public function testAnOwnerAddsAMemberAndAddingHimAgainOnlyWarns(): void
    {
        $commission = $this->aCommission('Team');
        $owner = $this->anOwnerOf($commission);
        $newcomer = static::aMembership()->getMainBeneficiary();
        $client = $this->clientOf($owner);

        $this->postAdd($client, $commission, $newcomer);

        $this->assertTrue($this->isInCommission($newcomer, $commission));
        $this->assertSame([$newcomer->getFirstname() . ' a bien été ajouté à la commission'], static::flashTexts($client, 'success'));

        $this->postAdd($client, $commission, $newcomer);
        $this->assertSame([$newcomer->getFirstname() . ' fait déjà partie de la commission'], static::flashTexts($client, 'error'));
    }

    public function testTheJsonAnswerOfTheAddTellsWhetherTheMemberWasAdded(): void
    {
        $commission = $this->aCommission('Team');
        $owner = $this->anOwnerOf($commission);
        $newcomer = static::aMembership()->getMainBeneficiary();
        $client = $this->clientOf($owner);

        $this->postAdd($client, $commission, $newcomer, true);
        $first = json_decode($client->getResponse()->getContent(), true);
        $this->postAdd($client, $commission, $newcomer, true);
        $second = json_decode($client->getResponse()->getContent(), true);

        $this->assertTrue($first['success']);
        $this->assertFalse($second['success']);
        $this->assertStringContainsString('fait déjà partie', $second['message']);
    }

    public function testAMemberWhoDoesNotOwnTheCommissionCannotAddSomeone(): void
    {
        $commission = $this->aCommission('Team');
        $newcomer = static::aMembership()->getMainBeneficiary();
        $client = $this->clientOf(static::aMembership()->getMainBeneficiary()->getUser());

        $this->postAdd($client, $commission, $newcomer);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertFalse($this->isInCommission($newcomer, $commission));
    }

    public function testAnOwnerRemovesAMember(): void
    {
        $commission = $this->aCommission('Team');
        $member = static::aMembership()->getMainBeneficiary();
        $member->addCommission($commission);
        static::persist($member);
        $owner = $this->anOwnerOf($commission);
        $client = $this->clientOf($owner);

        $client->request('POST', '/commissions/' . $commission->getId() . '/remove_beneficiary/', ['beneficiary' => $member->getId()], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

        $this->assertFalse($this->isInCommission($member, $commission));
        $answer = json_decode($client->getResponse()->getContent(), true);
        $this->assertTrue($answer['success']);
        $this->assertStringContainsString('a bien été retiré de la commission', $answer['message']);
    }

    public function testDeletingACommissionDetachesItsMembers(): void
    {
        $commission = $this->aCommission('Doomed');
        $member = static::aMembership()->getMainBeneficiary();
        $member->addCommission($commission);
        static::persist($member);
        $admin = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));
        $admin->request('DELETE', '/commissions/' . $commission->getId(), ['form' => ['_token' => static::csrfToken($admin, 'form')]]);
        $this->assertSame(403, $admin->getResponse()->getStatusCode());

        $super = $this->clientOf(static::aMemberWithRoles('ROLE_SUPER_ADMIN'));
        $super->request('DELETE', '/commissions/' . $commission->getId(), ['form' => ['_token' => static::csrfToken($super, 'form')]]);

        $this->assertTrue($super->getResponse()->isRedirect('/commissions/'));
        $this->assertSame(0, static::entityManager()->getRepository(Commission::class)->count([]));
        $this->assertCount(0, static::reloaded($member)->getCommissions());
    }

    // --- helpers ------------------------------------------------------------------------------

    private function clientOf(User $user): KernelBrowser
    {
        $client = static::createClient();
        static::logIn($client, $user);

        return $client;
    }

    private function aCommission(string $name): Commission
    {
        $commission = new Commission();
        $commission->setName($name);
        $commission->setDescription('Description of ' . $name);
        $commission->setEmail('commission@example.test');

        return static::persist($commission);
    }

    private function anOwnerOf(Commission $commission): User
    {
        $user = static::aMemberWithRoles();
        $beneficiary = $user->getBeneficiary();
        $beneficiary->addCommission($commission);
        $beneficiary->setOwn($commission);
        static::persist($beneficiary);
        static::entityManager()->clear();

        return static::entityManager()->find(User::class, $user->getId());
    }

    private function isInCommission(Beneficiary $beneficiary, Commission $commission): bool
    {
        $stored = static::reloaded($beneficiary);

        return $stored->getCommissions()->exists(function ($key, Commission $each) use ($commission) {
            return $each->getId() === $commission->getId();
        });
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postCommission(KernelBrowser $client, string $url, array $fields): void
    {
        static::postForm($client, $url, 'App_commission', $fields);
    }

    private function postAdd(KernelBrowser $client, Commission $commission, Beneficiary $who, bool $xhr = false): void
    {
        $client->request(
            'POST',
            '/commissions/' . $commission->getId() . '/add_beneficiary/',
            ['form' => ['beneficiary' => $who->getDisplayNameWithMemberNumber(), '_token' => static::csrfToken($client, 'form')]],
            [],
            $xhr ? ['HTTP_X-Requested-With' => 'XMLHttpRequest'] : []
        );
    }
}
