<?php

namespace App\Tests\Functional\Controller;

use App\Controller\SwipeCardController;
use App\Entity\Beneficiary;
use App\Entity\SwipeCard;
use App\Entity\User;
use App\Helper\SwipeCard as SwipeCardHelper;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UniqueSequence;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The badge (swipe card) screens: pairing, enabling, disabling, deleting and
 * logging in with a badge. The token and forged-post cases are in
 * BadgeSecurityTest.
 *
 * @internal
 */
class SwipeCardControllerTest extends FunctionalTestCase
{
    use ShiftScenarios;

    private const REFERER = 'http://localhost/profile/';

    public function testAMemberPairsABadgeAndItIsStoredWithoutItsCheckDigit(): void
    {
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);
        $code = $this->aFreeBadgeNumber();

        $this->post($client, '/sw/activate', ['code' => static::withCheckDigit($code), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertTrue($client->getResponse()->isRedirect(self::REFERER));
        $this->assertSame(['Le badge ' . $code . ' a bien été associé à ton compte.'], static::flashes($client)['success']);
        $card = static::entityManager()->getRepository(SwipeCard::class)->findOneBy(['code' => $code]);
        $this->assertSame($member->getBeneficiary()->getId(), $card->getBeneficiary()->getId());
        $this->assertSame(1, $card->getNumber());
        $this->assertTrue($card->getEnable());
    }

    public function testASecondBadgeOfTheSameMemberIsNumberedAfterTheFirst(): void
    {
        $member = $this->aMember();
        $this->aBadge($member->getBeneficiary(), false);
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/activate', ['code' => static::withCheckDigit($this->aFreeBadgeNumber()), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(2, static::entityManager()->getRepository(SwipeCard::class)->findOneBy(['enable' => true, 'beneficiary' => $member->getBeneficiary()])->getNumber());
    }

    /**
     * @dataProvider unusableCodes
     */
    public function testACodeThatIsNotABadgeNumberIsRefusedAndNothingIsStored(?string $code): void
    {
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);
        $fields = ['beneficiary' => $member->getBeneficiary()->getId()];
        if (null !== $code) {
            $fields['code'] = $code;
        }

        $this->post($client, '/sw/activate', $fields);

        $this->assertTrue($client->getResponse()->isRedirect(self::REFERER));
        $this->assertSame(['Hum, ces chiffres ne correspondent pas à un code badge valide... 🤔'], static::flashes($client)['error']);
        $this->assertSame(0, static::entityManager()->getRepository(SwipeCard::class)->count([]));
    }

    /**
     * @return array<string, array{null|string}>
     */
    public function unusableCodes(): array
    {
        $valid = static::withCheckDigit('200000009999');

        return [
            'wrong check digit' => [substr($valid, 0, 12) . (((int) substr($valid, -1) + 1) % 10)],
            'too short' => [substr($valid, 0, 11)],
            'too long' => [$valid . '0'],
            'letters' => ['abcdefghijklm'],
            'empty' => [''],
            'missing' => [null],
        ];
    }

    public function testTheExampleBadgeOfTheDocumentationCannotBePaired(): void
    {
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/activate', ['code' => static::withCheckDigit('421234567890'), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(1, count(static::flashes($client)['warning']));
        $this->assertSame(0, static::entityManager()->getRepository(SwipeCard::class)->count([]));
    }

    public function testABadgeAlreadyPairedToSomeoneElseCannotBePairedAgain(): void
    {
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/activate', ['code' => static::withCheckDigit($card->getCode()), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(['Ce badge est déjà associé à un autre utilisateur 👮'], static::flashes($client)['error']);
        $this->assertSame($holder->getBeneficiary()->getId(), static::reloaded($card)->getBeneficiary()->getId());
    }

    public function testAMemberWhoAlreadyHasAnActiveBadgeCannotPairAnotherOne(): void
    {
        $member = $this->aMember();
        $this->aBadge($member->getBeneficiary());
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/activate', ['code' => static::withCheckDigit($this->aFreeBadgeNumber()), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertSame(1, static::entityManager()->getRepository(SwipeCard::class)->count([]));
    }

    public function testAUserManagerGetsAMessageWhenTheMemberAlreadyHasAnActiveBadge(): void
    {
        $member = $this->aMember();
        $this->aBadge($member->getBeneficiary());
        $client = static::createAuthenticatedClient($this->aMember('ROLE_USER_MANAGER'));

        $this->post($client, '/sw/activate', ['code' => static::withCheckDigit($this->aFreeBadgeNumber()), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(['Il existe déjà un badge actif associé à ce compte'], static::flashes($client)['error']);
        $this->assertSame(1, static::entityManager()->getRepository(SwipeCard::class)->count([]));
    }

    public function testADisabledBadgeIsEnabledAgainByItsHolder(): void
    {
        $member = $this->aMember();
        $card = $this->aBadge($member->getBeneficiary(), false);
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/enable', ['code' => $this->encode($card->getCode()), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(['Le badge #1 a bien été réactivé'], static::flashes($client)['success']);
        $card = static::reloaded($card);
        $this->assertTrue($card->getEnable());
        $this->assertNull($card->getDisabledAt());
    }

    public function testABadgeCannotBeEnabledWhileAnotherOneIsActive(): void
    {
        $member = $this->aMember();
        $old = $this->aBadge($member->getBeneficiary(), false);
        $this->aBadge($member->getBeneficiary(), true, 2);
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/enable', ['code' => $this->encode($old->getCode()), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(['Tu as déjà un badge actif'], static::flashes($client)['error']);
        $this->assertFalse(static::reloaded($old)->getEnable());
    }

    public function testNobodyEnablesTheBadgeOfAnotherMember(): void
    {
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary(), false);
        $other = $this->aMember();
        $client = static::createAuthenticatedClient($other);

        $this->post($client, '/sw/enable', ['code' => $this->encode($card->getCode()), 'beneficiary' => $other->getBeneficiary()->getId()]);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertFalse(static::reloaded($card)->getEnable());
    }

    public function testEnablingAnUnknownBadgeSaysSo(): void
    {
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/enable', ['code' => $this->encode('999999999999'), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(['Aucun badge ne correspond à ce code'], static::flashes($client)['error']);
    }

    public function testDisablingABadgeKeepsItAndRemembersWhen(): void
    {
        $member = $this->aMember();
        $card = $this->aBadge($member->getBeneficiary());
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/disable', ['code' => $this->encode($card->getCode()), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(['Ce badge est maintenant désactivé'], static::flashes($client)['success']);
        $card = static::reloaded($card);
        $this->assertFalse($card->getEnable());
        $this->assertNotNull($card->getDisabledAt());
    }

    public function testDisablingAnUnknownBadgeSaysSo(): void
    {
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);

        $this->post($client, '/sw/disable', ['code' => $this->encode('999999999999'), 'beneficiary' => $member->getBeneficiary()->getId()]);

        $this->assertSame(['Aucune badge trouvé'], static::flashes($client)['error']);
    }

    public function testAUserManagerCannotDisableABadgeUnderTheNameOfAnotherBeneficiary(): void
    {
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());
        $other = $this->aMember();
        $client = static::createAuthenticatedClient($this->aMember('ROLE_USER_MANAGER'));

        $this->post($client, '/sw/disable', ['code' => $this->encode($card->getCode()), 'beneficiary' => $other->getBeneficiary()->getId()]);

        $this->assertSame(['Ce badge n\'appartient pas au bénéficiaire'], static::flashes($client)['error']);
        $this->assertTrue(static::reloaded($card)->getEnable());
    }

    public function testAnAdminDeletesABadge(): void
    {
        $card = $this->aBadge($this->aMember()->getBeneficiary());
        $client = static::createAuthenticatedClient($this->aMember('ROLE_ADMIN'));

        $this->post($client, '/sw/delete', ['code' => $this->encode($card->getCode())]);

        $this->assertSame(['Le badge a bien été supprimé'], static::flashes($client)['success']);
        $this->assertSame(0, static::entityManager()->getRepository(SwipeCard::class)->count(['code' => $card->getCode()]));
    }

    public function testDeletingAnUnknownBadgeSaysSo(): void
    {
        $client = static::createAuthenticatedClient($this->aMember('ROLE_ADMIN'));

        $this->post($client, '/sw/delete', ['code' => $this->encode('999999999999')]);

        $this->assertSame(['Aucune badge trouvé'], static::flashes($client)['error']);
    }

    public function testScanningTheQrCodeOfAnActiveBadgeLogsTheHolderIn(): void
    {
        $client = static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());
        static::entityManager()->clear();

        $client->request('GET', '/sw/in/' . urlencode($this->encode($card->getCode())));

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame($holder->getId(), $this->loggedInUserId($client));
    }

    public function testADisabledBadgeDoesNotLogInAndSaysItIsNotActive(): void
    {
        $client = static::createClient();
        $card = $this->aBadge($this->aMember()->getBeneficiary(), false);
        static::entityManager()->clear();

        $client->request('GET', '/sw/in/' . urlencode($this->encode($card->getCode())));

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame(["Oups, ce badge n'est pas actif ou n'est pas associé à un compte"], static::flashes($client)['error']);
        $this->assertArrayNotHasKey('warning', static::flashes($client));
        $this->assertNull($this->loggedInUserId($client));
    }

    /**
     * A badge that was paired by the staff but never activated by its holder
     * tells him where to activate it.
     */
    public function testABadgeNeverActivatedInvitesItsHolderToLogInFirst(): void
    {
        $client = static::createClient();
        $card = new SwipeCard();
        $card->setBeneficiary($this->aMember()->getBeneficiary());
        $card->setCode('200000' . str_pad((string) UniqueSequence::next(), 6, '0', STR_PAD_LEFT));
        $card->setNumber(1);
        static::persist($card);
        static::entityManager()->clear();

        $client->request('GET', '/sw/in/' . urlencode($this->encode($card->getCode())));

        $this->assertArrayHasKey('error', static::flashes($client));
        $this->assertCount(1, static::flashes($client)['warning']);
        $this->assertNull($this->loggedInUserId($client));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(KernelBrowser $client, string $path, array $fields): void
    {
        $fields['_token'] = static::csrfToken($client, SwipeCardController::CSRF_TOKEN_ID);
        // The action walks collections that only a loaded entity has.
        static::entityManager()->clear();
        $client->request('POST', $path, $fields, [], ['HTTP_REFERER' => self::REFERER]);
    }

    private function loggedInUserId(KernelBrowser $client): ?int
    {
        $serialized = $client->getRequest()->getSession()->get('_security_main');
        if (null === $serialized) {
            return null;
        }
        $user = unserialize($serialized)->getUser();

        return $user instanceof User ? $user->getId() : null;
    }

    private function aMember(?string $role = null): User
    {
        $user = UserBuilder::aUser();
        if (null !== $role) {
            $user->withRoles($role);
        }

        return static::persist(
            MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser($user))->build()
        )->getMainBeneficiary()->getUser();
    }

    private function aBadge(Beneficiary $holder, bool $enabled = true, int $number = 1): SwipeCard
    {
        $card = new SwipeCard();
        $card->setBeneficiary($holder);
        $card->setCode($this->aFreeBadgeNumber());
        $card->setNumber($number);
        $card->setEnable(true);
        static::persist($card);
        if (!$enabled) {
            // Disabled once saved, as the holder does: saving a new card clears its disabling date.
            $card->setEnable(false);
            static::persist($card);
        }

        return $card;
    }

    private function aFreeBadgeNumber(): string
    {
        return '200000' . str_pad((string) UniqueSequence::next(), 6, '0', STR_PAD_LEFT);
    }

    /**
     * A 12-digit badge number followed by its EAN-13 check digit, as a reader sends it.
     */
    private static function withCheckDigit(string $code): string
    {
        foreach (range(0, 9) as $digit) {
            if (SwipeCard::checkEAN13($code . $digit)) {
                return $code . $digit;
            }
        }

        throw new \LogicException(sprintf('No EAN-13 check digit for %s.', $code));
    }

    private function encode(string $code): string
    {
        return static::$container->get(SwipeCardHelper::class)->vigenereEncode($code);
    }
}
