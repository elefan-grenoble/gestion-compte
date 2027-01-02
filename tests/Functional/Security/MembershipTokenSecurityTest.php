<?php

namespace App\Tests\Functional\Security;

use App\Entity\AnonymousBeneficiary;
use App\Entity\Membership;
use App\Entity\Registration;
use App\Entity\User;
use App\Helper\SwipeCard;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The `?token=` parameter that gives a viewer (ROLE_USER_VIEWER) who opened a
 * membership through /member/edit the right to edit it (MembershipVoter).
 *
 * The token was md5(membership id . member number . session key . username .
 * day of month). The session key is only written by /member/edit, which an
 * ordinary member cannot reach: for them the key was empty, and every other
 * term is known to them. They could compute the token of any membership.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class MembershipTokenSecurityTest extends FunctionalTestCase
{
    use ShiftScenarios;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    // --- an ordinary member, with a token computed from public values -------

    public function testAnOrdinaryMemberCannotViewAnotherMembershipWithAComputedToken(): void
    {
        $client = static::createClient();
        $me = static::aMembership()->getMainBeneficiary()->getUser();
        $other = static::aMembership();
        static::logIn($client, $me);

        $client->request('GET', sprintf('/member/%d/show?token=%s', $other->getMemberNumber(), self::legacyToken($other, $me)));

        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    public function testAnOrdinaryMemberCannotEditAnotherMembershipWithAComputedToken(): void
    {
        $client = static::createClient();
        $me = static::aMembership()->getMainBeneficiary()->getUser();
        $other = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build());
        static::logIn($client, $me);

        $this->postRegistration($client, $other, $me, self::legacyToken($other, $me));

        $this->assertCount(1, static::reloaded($other)->getRegistrations(), 'A registration was recorded.');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * A viewer who has not opened anything through /member/edit has no
     * session key either: they view (their role), they do not edit.
     */
    public function testAViewerWhoDidNotGoThroughTheFirewallCannotEditWithAComputedToken(): void
    {
        $client = static::createClient();
        $viewer = $this->aViewer();
        $other = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build());
        static::logIn($client, $viewer);

        $this->postRegistration($client, $other, $viewer, self::legacyToken($other, $viewer));

        $this->assertCount(1, static::reloaded($other)->getRegistrations(), 'A registration was recorded.');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    // --- the legitimate path ------------------------------------------------

    /**
     * A viewer opens a membership through /member/edit, is redirected to its
     * page with a token, and that token lets them record a re-registration.
     *
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAViewerEditsTheMembershipOpenedThroughTheFirewall(): void
    {
        $client = static::createClient();
        $viewer = $this->aViewer();
        $other = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build());
        static::logIn($client, $viewer);

        $token = $this->openThroughFirewall($client, $other);

        $crawler = $client->request('GET', sprintf('/member/%d/show?token=%s', $other->getMemberNumber(), $token));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $action = $crawler->filterXPath('//form[@name="registration"]')->attr('action');
        $this->assertStringContainsString('token=' . $token, $action, 'The registration form carries the token.');

        $this->postRegistration($client, $other, $viewer, $token);

        $this->assertSame(['Enregistrement effectuée'], static::flashes($client)['success'] ?? [], (string) $client->getResponse()->getStatusCode());
        $this->assertCount(2, static::reloaded($other)->getRegistrations());
        // The redirection after the action carries the same token.
        $this->assertSame($token, self::tokenOf($client->getResponse()->headers->get('Location')));
    }

    /**
     * The token is bound to the membership: the one obtained for a membership
     * does not open another.
     */
    public function testTheTokenOfAMembershipDoesNotEditAnother(): void
    {
        $client = static::createClient();
        $viewer = $this->aViewer();
        $opened = static::aMembership();
        $other = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build());
        static::logIn($client, $viewer);

        $token = $this->openThroughFirewall($client, $opened);
        $this->postRegistration($client, $other, $viewer, $token);

        $this->assertCount(1, static::reloaded($other)->getRegistrations(), 'A registration was recorded.');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * The token is bound to the session it was issued in: replayed by another
     * viewer, who has their own session key, it is refused.
     */
    public function testTheTokenOfAViewerIsRefusedInAnotherSession(): void
    {
        $client = static::createClient();
        $viewer = $this->aViewer();
        $otherViewer = $this->aViewer();
        $unrelated = static::aMembership();
        $target = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build());

        static::logIn($client, $viewer);
        $token = $this->openThroughFirewall($client, $target);

        $client->getCookieJar()->clear();
        $client->restart();
        static::logIn($client, $otherViewer);
        $this->openThroughFirewall($client, $unrelated);
        $this->postRegistration($client, $target, $otherViewer, $token);

        $this->assertCount(1, static::reloaded($target)->getRegistrations(), 'A registration was recorded.');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * Same replay by the same viewer, logged in again: only the session key
     * differs between the two sessions, so this is what holds the token to
     * its session. The new session gets a key of its own first, otherwise the
     * refusal would only prove that a session without a key gets nothing.
     */
    public function testTheTokenOfAViewerIsRefusedInANewSessionOfTheSameViewer(): void
    {
        $client = static::createClient();
        $viewer = $this->aViewer();
        $unrelated = static::aMembership();
        $target = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build());

        static::logIn($client, $viewer);
        $token = $this->openThroughFirewall($client, $target);

        $client->getCookieJar()->clear();
        $client->restart();
        static::logIn($client, $viewer);
        $this->openThroughFirewall($client, $unrelated);
        $this->postRegistration($client, $target, $viewer, $token);

        $this->assertCount(1, static::reloaded($target)->getRegistrations(), 'A registration was recorded.');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    // --- no token to give: the redirection goes where the user may go ----------

    /**
     * A member who is logged in when they complete a membership from an
     * invitation link has no session key, so no token, and no right to view
     * the new membership: they land on the home page with the confirmation,
     * not on a 403.
     */
    public function testAMemberWhoCompletesAnInvitationWhileLoggedInIsNotSentToAForbiddenPage(): void
    {
        $client = static::createClient();
        $me = static::aMembership()->getMainBeneficiary()->getUser();
        $invitation = new AnonymousBeneficiary();
        $invitation->setEmail('invited-while-logged-in@test.local');
        $invitation->setAmount('25');
        $invitation->setMode(Registration::TYPE_CASH);
        $invitation->setRegistrar($me);
        static::persist($invitation);
        $code = (new SwipeCard($client->getContainer()->getParameter('swipe_card_secret')))->vigenereEncode('invited-while-logged-in@test.local');
        static::logIn($client, $me);

        $crawler = $client->request('GET', '/member/new?code=' . urlencode($code));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $form = $crawler->selectButton('Adhérer')->form([
            'App_membership[mainBeneficiary][firstname]' => 'Ivy',
            'App_membership[mainBeneficiary][lastname]' => 'Invited',
            'App_membership[mainBeneficiary][address][street1]' => '1 rue du Test',
            'App_membership[mainBeneficiary][address][zipcode]' => '38000',
            'App_membership[mainBeneficiary][address][city]' => 'Grenoble',
        ]);
        $client->submit($form);

        $this->assertSame(['La nouvelle adhésion a bien été prise en compte !'], static::flashes($client)['success'] ?? [], sprintf('Answered %d.', $client->getResponse()->getStatusCode()));
        $this->assertTrue($client->getResponse()->isRedirect('/'), (string) $client->getResponse()->headers->get('Location'));
        $client->followRedirect();
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('La nouvelle adhésion a bien été prise en compte !', (string) $client->getResponse()->getContent());
    }

    /**
     * ROLE_SHIFT_MANAGER records a time log but does not view memberships.
     * The time log form is named after its block prefix, App_note.
     */
    public function testAShiftManagerWhoRecordsATimeLogIsNotSentToAForbiddenPage(): void
    {
        $client = static::createClient();
        $manager = $this->aUserWithRole('ROLE_SHIFT_MANAGER');
        $target = static::aMembership();
        static::logIn($client, $manager);
        $before = count(static::reloaded($target)->getTimeLogs());

        $client->request('POST', sprintf('/time_log/%d/new', $target->getId()), ['App_note' => [
            'description' => 'Coup de main',
            'time' => '30',
            '_token' => static::csrfToken($client, 'App_note'),
        ]]);

        $this->assertCount($before + 1, static::reloaded($target)->getTimeLogs(), 'The time log was not recorded.');
        $this->assertTrue($client->getResponse()->isRedirect('/'), (string) $client->getResponse()->headers->get('Location'));
        $client->followRedirect();
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('Le log de temps a bien été créé !', (string) $client->getResponse()->getContent());
    }

    /**
     * The token the application computed before the fix, from values the
     * member knows: no session key for who did not go through /member/edit.
     */
    private static function legacyToken(Membership $membership, User $user): string
    {
        return md5($membership->getId() . $membership->getMemberNumber() . $user->getUsername() . date('d'));
    }

    private function aViewer(): User
    {
        return $this->aUserWithRole('ROLE_USER_VIEWER');
    }

    private function aUserWithRole(string $role): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser(UserBuilder::aUser()->withRoles($role)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    /**
     * Submits /member/edit for the given membership and returns the token of
     * the redirection to its page.
     */
    private function openThroughFirewall(KernelBrowser $client, Membership $membership): string
    {
        $crawler = $client->request('GET', '/member/edit');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $client->submit($crawler->selectButton('form_edit')->form([
            'form[member_number]' => $membership->getMemberNumber(),
        ]));

        $location = (string) $client->getResponse()->headers->get('Location');
        $this->assertStringContainsString(sprintf('/member/%d/show', $membership->getMemberNumber()), $location);
        $token = self::tokenOf($location);
        $this->assertNotSame('', $token, 'The redirection carries a token.');

        return $token;
    }

    private static function tokenOf(?string $url): string
    {
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

        return (string) ($query['token'] ?? '');
    }

    private function postRegistration(KernelBrowser $client, Membership $member, User $registrar, string $token): void
    {
        $client->request('POST', sprintf('/member/%d/newRegistration?token=%s', $member->getMemberNumber(), $token), ['registration' => [
            'date' => (new \DateTime('today'))->format('Y-m-d'),
            'amount' => '25',
            'registrar' => $registrar->getId(),
            'mode' => Registration::TYPE_CASH,
            'is_new' => '1',
            '_token' => static::csrfToken($client, 'registration'),
        ]]);
    }
}
