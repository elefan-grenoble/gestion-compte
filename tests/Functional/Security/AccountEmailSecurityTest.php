<?php

namespace App\Tests\Functional\Security;

use App\Entity\Formation;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The email of an account receives its password reset link: whoever changes
 * it can take the account over, with its roles.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class AccountEmailSecurityTest extends FunctionalTestCase
{
    private const NEW_EMAIL = 'chosen-by-the-editor@test.local';

    /**
     * The whole path: change the email, ask for a new password, follow the
     * link received, and be logged in with the roles of the account.
     */
    public function testAUserManagerCannotTakeOverASuperAdminAccount(): void
    {
        static::createClient();
        $superAdmin = $this->aMember('ROLE_SUPER_ADMIN');
        $client = static::createAuthenticatedClient($this->aMember('ROLE_USER_MANAGER'));

        $this->changeEmail($client, $superAdmin);

        $visitor = static::createClient();
        $visitor->request('POST', '/resetting/send-email', ['username' => $superAdmin->getUsername()]);
        $email = static::getMailerMessage();
        $this->assertNotNull($email, 'Precondition: the reset email is sent.');
        $recipient = $email->getTo()[0]->getAddress();

        $crawler = $visitor->request('GET', '/resetting/reset/' . $this->reloaded($superAdmin)->getConfirmationToken());
        $visitor->submit($crawler->filterXPath('//form[contains(@action, "/resetting/reset/")]')->form([
            'fos_user_resetting_form[plainPassword][first]' => 'a-new-password',
            'fos_user_resetting_form[plainPassword][second]' => 'a-new-password',
        ]));
        $token = $visitor->getContainer()->get('session')->get('_security_main');
        $this->assertNotNull($token, 'Precondition: the reset link logs its user in.');
        $this->assertContains('ROLE_SUPER_ADMIN', unserialize($token)->getRoleNames(), 'Precondition: with the roles of the account.');

        $this->assertNotSame(self::NEW_EMAIL, $recipient, 'The reset link of the super admin went to the address chosen by the user manager.');
    }

    /**
     * @dataProvider refusedChanges
     */
    public function testTheEmailOfAnAccountWithMoreRightsCannotBeChanged(string $editorRole, string $targetRole): void
    {
        static::createClient();
        $target = $this->aMember($targetRole);
        $client = static::createAuthenticatedClient($this->aMember($editorRole));

        $this->changeEmail($client, $target);

        $this->assertSame($target->getEmail(), $this->reloaded($target)->getEmail());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function refusedChanges(): array
    {
        return [
            'user manager, super admin' => ['ROLE_USER_MANAGER', 'ROLE_SUPER_ADMIN'],
            'user manager, admin' => ['ROLE_USER_MANAGER', 'ROLE_ADMIN'],
            'user manager, finance manager' => ['ROLE_USER_MANAGER', 'ROLE_FINANCE_MANAGER'],
            'admin, super admin' => ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'],
        ];
    }

    /**
     * A role held through a formation counts as much as one set on the account.
     */
    public function testARoleGivenByAFormationProtectsTheEmailToo(): void
    {
        static::createClient();
        $formation = new Formation();
        $formation->setName('Admins by formation');
        // no setter: the roles of a formation are only written in the database
        $roles = new \ReflectionProperty(Formation::class, 'roles');
        $roles->setAccessible(true);
        $roles->setValue($formation, ['ROLE_ADMIN']);
        static::persist($formation);
        $target = $this->aMember();
        $target->getBeneficiary()->addFormation($formation);
        static::entityManager()->flush();
        $client = static::createAuthenticatedClient($this->aMember('ROLE_USER_MANAGER'));

        $this->changeEmail($client, $target);

        $this->assertSame($target->getEmail(), $this->reloaded($target)->getEmail());
    }

    /**
     * @dataProvider allowedChanges
     */
    public function testTheEmailOfAnAccountWithoutMoreRightsCanBeChanged(string $editorRole, ?string $targetRole): void
    {
        static::createClient();
        $target = $this->aMember($targetRole);
        $client = static::createAuthenticatedClient($this->aMember($editorRole));

        $this->changeEmail($client, $target);

        $this->assertSame(self::NEW_EMAIL, $this->reloaded($target)->getEmail());
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public function allowedChanges(): array
    {
        return [
            'user manager, member' => ['ROLE_USER_MANAGER', null],
            'user manager, viewer' => ['ROLE_USER_MANAGER', 'ROLE_USER_VIEWER'],
            'admin, user manager' => ['ROLE_ADMIN', 'ROLE_USER_MANAGER'],
            'super admin, admin' => ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN'],
        ];
    }

    /**
     * Both beneficiaries of a membership may edit it, each has their own
     * account: a member without any role does not take over the account of
     * the other one, who may be an admin.
     */
    public function testAMemberCannotChangeTheEmailOfTheAdminTheyShareAMembershipWith(): void
    {
        static::createClient();
        $membership = static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser(UserBuilder::aUser()->withRoles('ROLE_ADMIN')))
                ->withBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser(UserBuilder::aUser()))
                ->build()
        );
        $admin = $membership->getMainBeneficiary()->getUser();
        $member = null;
        foreach ($membership->getBeneficiaries() as $beneficiary) {
            if ($beneficiary->getUser() !== $admin) {
                $member = $beneficiary->getUser();
            }
        }
        $client = static::createAuthenticatedClient($member);

        $this->changeEmail($client, $admin);

        $this->assertSame($admin->getEmail(), $this->reloaded($admin)->getEmail());
    }

    public function testAnAccountCanChangeItsOwnEmail(): void
    {
        static::createClient();
        $superAdmin = $this->aMember('ROLE_SUPER_ADMIN');
        $client = static::createAuthenticatedClient($superAdmin);

        $this->changeEmail($client, $superAdmin);

        $this->assertSame(self::NEW_EMAIL, $this->reloaded($superAdmin)->getEmail());
    }

    /**
     * Posts the edition form with another email, whether or not the page
     * lets the field be filled in: a request can always be forged.
     */
    private function changeEmail(KernelBrowser $client, User $target): void
    {
        $url = sprintf('/beneficiary/%d/edit', $target->getBeneficiary()->getId());
        $crawler = $client->request('GET', $url);
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'Precondition: the edition form opens.');

        $form = $crawler->selectButton('Modifier')->form();
        $values = $form->getPhpValues();
        $name = array_key_first($values);
        $this->assertArrayHasKey('lastname', $values[$name], 'Precondition: this is the form of the beneficiary.');
        $values[$name]['user']['email'] = self::NEW_EMAIL;
        $values[$name]['lastname'] = 'Renamed';

        $client->request('POST', $url, $values);

        $this->assertTrue($client->getResponse()->isRedirect(), 'Precondition: the form is accepted.');
        $this->assertSame('RENAMED', mb_strtoupper($this->reloaded($target)->getBeneficiary()->getLastname()), 'The other fields are saved.');
    }

    private function aMember(?string $role = null): User
    {
        $user = UserBuilder::aUser();
        if (null !== $role) {
            $user->withRoles($role);
        }

        return static::persist(
            MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser($user))->build()
        )->getMainBeneficiary()->getUser();
    }

    private function reloaded(User $user): User
    {
        $em = static::entityManager();
        $em->clear();

        return $em->find(User::class, $user->getId());
    }
}
