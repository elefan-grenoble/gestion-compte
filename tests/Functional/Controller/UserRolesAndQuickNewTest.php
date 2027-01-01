<?php

namespace App\Tests\Functional\Controller;

use App\Entity\AnonymousBeneficiary;
use App\Entity\Registration;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Roles given to and taken from a user (rules of who may touch ROLE_ADMIN,
 * CSRF token) and the "quick new" pre-registration of a member.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class UserRolesAndQuickNewTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    // --- roles ---------------------------------------------------------------------------

    public function testAnAdminGivesARoleToAMember(): void
    {
        $target = static::aMemberWithRoles();
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->changeRole($client, 'addRole', $target, 'ROLE_SHIFT_MANAGER');

        $this->assertTrue(static::reloaded($target)->hasRole('ROLE_SHIFT_MANAGER'));
        $this->assertSame(['Le rôle ROLE_SHIFT_MANAGER a bien été ajouté à ' . $target], static::flashTexts($client, 'success'));
        $this->assertMatchesRegularExpression('#/member/' . $target->getBeneficiary()->getMembership()->getMemberNumber() . '(/|$)#', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testGivingARoleTheMemberHasAlreadyChangesNothingAndWarns(): void
    {
        $target = static::aMemberWithRoles('ROLE_SHIFT_MANAGER');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->changeRole($client, 'addRole', $target, 'ROLE_SHIFT_MANAGER');

        $this->assertSame([$target . ' possède déjà le rôle ROLE_SHIFT_MANAGER'], static::flashTexts($client, 'warning'));
    }

    public function testOnlyASuperAdminGivesTheAdminRole(): void
    {
        $target = static::aMemberWithRoles();
        $admin = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->changeRole($admin, 'addRole', $target, 'ROLE_ADMIN');

        $this->assertFalse(static::reloaded($target)->hasRole('ROLE_ADMIN'));
        $this->assertSame(["Vous n'avez pas les droits pour ajouter le rôle ROLE_ADMIN"], static::flashTexts($admin, 'warning'));

        $super = $this->clientOf(static::aMemberWithRoles('ROLE_SUPER_ADMIN'));
        $this->changeRole($super, 'addRole', $target, 'ROLE_ADMIN');

        $this->assertTrue(static::reloaded($target)->hasRole('ROLE_ADMIN'));
    }

    public function testOnlyASuperAdminTakesTheAdminRoleAway(): void
    {
        $target = static::aMemberWithRoles('ROLE_ADMIN');
        $admin = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->changeRole($admin, 'removeRole', $target, 'ROLE_ADMIN');

        $this->assertTrue(static::reloaded($target)->hasRole('ROLE_ADMIN'));
        $this->assertSame(["Vous n'avez pas les droits pour retirer le rôle ROLE_ADMIN"], static::flashTexts($admin, 'warning'));

        $super = $this->clientOf(static::aMemberWithRoles('ROLE_SUPER_ADMIN'));
        $this->changeRole($super, 'removeRole', $target, 'ROLE_ADMIN');

        $this->assertFalse(static::reloaded($target)->hasRole('ROLE_ADMIN'));
        $this->assertSame(['Le rôle ROLE_ADMIN a bien été retiré à ' . $target], static::flashTexts($super, 'success'));
    }

    public function testAnAdminTakesAnotherRoleAwayAndCannotRemoveOneTheMemberDoesNotHave(): void
    {
        $target = static::aMemberWithRoles('ROLE_USER_MANAGER');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->changeRole($client, 'removeRole', $target, 'ROLE_SHIFT_MANAGER');
        $this->assertSame([$target . ' ne possède pas le rôle ROLE_SHIFT_MANAGER'], static::flashTexts($client, 'warning'));
        $this->assertTrue(static::reloaded($target)->hasRole('ROLE_USER_MANAGER'));

        $this->changeRole($client, 'removeRole', $target, 'ROLE_USER_MANAGER');
        $this->assertFalse(static::reloaded($target)->hasRole('ROLE_USER_MANAGER'));
    }

    public function testAMemberWithoutTheAdminRoleCannotChangeRoles(): void
    {
        $target = static::aMemberWithRoles();
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_MANAGER'));

        $client->request('POST', sprintf('/user/%d/addRole/ROLE_SHIFT_MANAGER', $target->getId()), ['_token' => static::csrfToken($client, 'user_role_' . $target->getId() . '_ROLE_SHIFT_MANAGER')]);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertFalse(static::reloaded($target)->hasRole('ROLE_SHIFT_MANAGER'));
    }

    // --- quick new ------------------------------------------------------------------------

    public function testAPreRegistrationIsStoredWithItsAmountModeAndRegistrar(): void
    {
        $user = static::aMemberWithRoles('ROLE_USER_VIEWER');
        $client = $this->clientOf($user);

        $this->postQuickNew($client, ['email' => 'new.member@example.test', 'amount' => '15.10', 'mode' => Registration::TYPE_CHECK]);

        $pre = static::entityManager()->getRepository(AnonymousBeneficiary::class)->findOneBy(['email' => 'new.member@example.test']);
        $this->assertNotNull($pre, 'The pre-registration must be stored: ' . static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertSame('15.10', (string) $pre->getAmount());
        $this->assertSame(Registration::TYPE_CHECK, $pre->getMode());
        $this->assertSame($user->getId(), $pre->getRegistrar()->getId());
        $this->assertTrue($client->getResponse()->isRedirect('/user/quick_new'));
        $this->assertSame(['La nouvelle adhésion a bien été prise en compte !'], static::flashTexts($client, 'success'));
    }

    /**
     * @dataProvider providePreRegistrationsThatAreRefused
     */
    public function testAPreRegistrationWithoutWhatItNeedsIsRefused(array $fields, string $expectedError): void
    {
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        $this->postQuickNew($client, $fields);

        $this->assertSame(0, static::entityManager()->getRepository(AnonymousBeneficiary::class)->count([]));
        static::assertResponseHas($client, $expectedError);
    }

    public function providePreRegistrationsThatAreRefused(): iterable
    {
        yield 'no amount' => [['email' => 'a@example.test', 'amount' => '', 'mode' => Registration::TYPE_CASH], 'Pour une nouvelle adhésion, merci de saisir un montant'];

        yield 'zero amount' => [['email' => 'a@example.test', 'amount' => '0', 'mode' => Registration::TYPE_CASH], 'Pour une nouvelle adhésion, merci de saisir un montant'];

        yield 'no payment mode' => [['email' => 'a@example.test', 'amount' => '15', 'mode' => ''], 'Merci de saisir le moyen de paiement'];

        yield 'no email' => [['email' => '', 'amount' => '15', 'mode' => Registration::TYPE_CASH], "L'email doit être saisie"];
    }

    public function testAPreRegistrationWithoutAmountIsAcceptedWhenPaidThroughHelloasso(): void
    {
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        $this->postQuickNew($client, ['email' => 'hello@example.test', 'amount' => '', 'mode' => Registration::TYPE_HELLOASSO]);

        $this->assertNotNull(static::entityManager()->getRepository(AnonymousBeneficiary::class)->findOneBy(['email' => 'hello@example.test']));
    }

    public function testAPreRegistrationRefusesTheEmailOfAnExistingAccount(): void
    {
        $existing = static::aMemberWithRoles();
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        $this->postQuickNew($client, ['email' => $existing->getEmail(), 'amount' => '15', 'mode' => Registration::TYPE_CASH]);

        $this->assertSame(0, static::entityManager()->getRepository(AnonymousBeneficiary::class)->count([]));
        static::assertResponseHas($client, 'Cet email est déjà utilisé.');
    }

    public function testTheEmailsOfTheOtherBeneficiariesAreStoredAsOneCommaSeparatedString(): void
    {
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        $this->postQuickNew($client, [
            'email' => 'main@example.test',
            'amount' => '15',
            'mode' => Registration::TYPE_CASH,
            'beneficiaries_emails' => ['second@example.test', 'third@example.test'],
        ]);

        $pre = static::entityManager()->getRepository(AnonymousBeneficiary::class)->findOneBy(['email' => 'main@example.test']);
        $this->assertNotNull($pre, static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertSame('second@example.test, third@example.test', $pre->getBeneficiariesEmails());
    }

    /**
     * The extra beneficiaries are invited when the member finalises his
     * account: a field left blank must not become an invitation.
     *
     * @dataProvider provideBlankExtraEmails
     */
    public function testAnExtraBeneficiaryEmailLeftBlankIsNotOneToInvite(array $emails, array $toInvite): void
    {
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        $this->postQuickNew($client, [
            'email' => 'main@example.test',
            'amount' => '15',
            'mode' => Registration::TYPE_CASH,
            'beneficiaries_emails' => $emails,
        ]);

        $pre = static::entityManager()->getRepository(AnonymousBeneficiary::class)->findOneBy(['email' => 'main@example.test']);
        $this->assertNotNull($pre, static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertSame($toInvite, array_values($pre->getBeneficiariesEmailsAsArray()));
    }

    public function provideBlankExtraEmails(): iterable
    {
        yield 'the only field, shown empty by default' => [[''], []];

        yield 'one of two fields' => [['second@example.test', ''], ['second@example.test']];
    }

    // --- helpers ------------------------------------------------------------------------------

    private function clientOf(User $user): KernelBrowser
    {
        $client = static::createClient();
        static::logIn($client, $user);

        return $client;
    }

    private function changeRole(KernelBrowser $client, string $action, User $target, string $role): void
    {
        $client->request('POST', sprintf('/user/%d/%s/%s', $target->getId(), $action, $role), ['_token' => static::csrfToken($client, sprintf('user_role_%d_%s', $target->getId(), $role))]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postQuickNew(KernelBrowser $client, array $fields): void
    {
        static::postForm($client, '/user/quick_new', 'anonymous_beneficiary', $fields);
    }
}
