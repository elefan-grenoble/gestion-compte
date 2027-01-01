<?php

namespace App\Tests\Functional\Security;

use App\Controller\SwipeCardController;
use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Entity\SwipeCard;
use App\Entity\User;
use App\Helper\QrCodePng;
use App\Helper\SwipeCard as SwipeCardHelper;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\Security\KnownOpenVulnerability;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Badges (swipe cards): the card reader (I-SEC-4), the badge images (I-SEC-9)
 * and the badge management forms (I-SEC-6).
 *
 * @internal
 */
class BadgeSecurityTest extends FunctionalTestCase
{
    use KnownOpenVulnerability;

    /** SWIPE_CARD_SECRET in .env.test. */
    private const SWIPE_CARD_SECRET = 'SwipeSecretToEncryptNumberInUrl';

    /** The badge management forms redirect to where they were sent from. */
    private const REFERER = ['HTTP_REFERER' => 'http://localhost/profile/'];

    /**
     * I-SEC-4 (SEC.2-2, SPEC.3): /card_reader/check is public, so anyone who
     * knows (or forges, C-SEC-4) a badge number validates its holder's shift.
     */
    public function testAnonymousVisitorCannotValidateAShiftWithABadgeNumber(): void
    {
        $client = static::createClient();
        $holder = $this->aMember()->getBeneficiary();
        $card = $this->aBadge($holder);
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime('-1 hour'))->bookedBy($holder)->build();
        static::persist($shift->getJob(), $shift);

        $client->request('POST', '/card_reader/check', ['swipe_code' => self::ean13($card->getCode())]);

        $this->assertSecureOrKnownOpen('I-SEC-4', 'an anonymous POST with a badge number validates the holder\'s ongoing shift', function () use ($shift) {
            static::entityManager()->clear();
            $this->assertFalse(
                (bool) static::entityManager()->find(Shift::class, $shift->getId())->getWasCarriedOut(),
                'An anonymous request validated the shift.'
            );
        });
    }

    /**
     * The badge images are restricted to the badge holder and the user
     * managers (I-SEC-9, SPEC.4: they were public, whoever got the encoded
     * code, which is in the URL, printed a working copy of the badge).
     *
     * @dataProvider badgeImages
     */
    public function testAnonymousVisitorCannotDownloadABadgeImage(string $image): void
    {
        $client = static::createClient();
        $card = $this->aBadge($this->aMember()->getBeneficiary());

        $client->request('GET', sprintf('/sw/%s/%s', urlencode(self::encode($card->getCode())), $image));

        $this->assertTrue($client->getResponse()->isRedirect('http://localhost/login'));
    }

    /**
     * @dataProvider badgeImages
     */
    public function testAnotherMemberCannotDownloadABadgeImage(string $image): void
    {
        static::createClient();
        $card = $this->aBadge($this->aMember()->getBeneficiary());

        $client = static::createAuthenticatedClient($this->aMember());
        $client->request('GET', sprintf('/sw/%s/%s', urlencode(self::encode($card->getCode())), $image));

        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * @dataProvider badgeImages
     */
    public function testAUserManagerDownloadsTheBadgeImageOfAMember(string $image): void
    {
        static::createClient();
        $card = $this->aBadge($this->aMember()->getBeneficiary());

        $client = static::createAuthenticatedClient($this->aMember('ROLE_USER_MANAGER'));
        $client->request('GET', sprintf('/sw/%s/%s', urlencode(self::encode($card->getCode())), $image));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame('image/png', $client->getResponse()->headers->get('Content-Type'));
    }

    /**
     * @return array<string, array{string}>
     */
    public function badgeImages(): array
    {
        return ['barcode' => ['br.png'], 'QR code' => ['qr.png']];
    }

    /**
     * The QR code of a badge is a PNG of the badge link (C-BUG-7: the route
     * called the endroid/qr-code 3 API while version 4 is installed, and
     * crashed whoever asked).
     */
    public function testTheHolderDownloadsTheQrCodeOfTheirBadge(): void
    {
        static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());

        $client = static::createAuthenticatedClient($holder);
        $client->request('GET', sprintf('/sw/%s/qr.png', urlencode(self::encode($card->getCode()))));

        $response = $client->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $response->getContent());
        $this->assertSame([QrCodePng::SIZE, QrCodePng::SIZE], array_slice(getimagesizefromstring($response->getContent()), 0, 2));
    }

    /**
     * The badge forms carry a CSRF token (I-SEC-6, SEC.3-5: without it, a
     * forged POST from any page disabled the badge of whoever opened it, no
     * shop access).
     */
    public function testAForgedPostCannotDisableABadge(): void
    {
        static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());

        $client = static::createAuthenticatedClient($holder);
        $client->request('POST', '/sw/disable', [
            'code' => self::encode($card->getCode()),
            'beneficiary' => $holder->getBeneficiary()->getId(),
        ], [], self::REFERER);

        $this->assertTrue($this->reloaded($card)->getEnable(), 'A POST without CSRF token disabled the badge.');
    }

    /**
     * I-SEC-6: same for re-enabling a disabled badge.
     */
    public function testAForgedPostCannotEnableABadge(): void
    {
        static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary(), false);

        $client = static::createAuthenticatedClient($holder);
        $client->request('POST', '/sw/enable', [
            'code' => self::encode($card->getCode()),
            'beneficiary' => $holder->getBeneficiary()->getId(),
        ], [], self::REFERER);

        $this->assertFalse($this->reloaded($card)->getEnable(), 'A POST without CSRF token enabled the badge.');
    }

    /**
     * I-SEC-6: pairing a badge the attacker holds with the victim's account.
     */
    public function testAForgedPostCannotPairABadge(): void
    {
        static::createClient();
        $victim = $this->aMember();

        $client = static::createAuthenticatedClient($victim);
        $client->request('POST', '/sw/activate', [
            'code' => self::ean13('200000000042'),
            'beneficiary' => $victim->getBeneficiary()->getId(),
        ], [], self::REFERER);

        $this->assertSame(0, static::entityManager()->getRepository(SwipeCard::class)->count(['code' => '200000000042']), 'A POST without CSRF token paired the badge.');
    }

    /**
     * I-SEC-6: deleting a badge, for an admin.
     */
    public function testAForgedPostCannotDeleteABadge(): void
    {
        static::createClient();
        $card = $this->aBadge($this->aMember()->getBeneficiary());

        $client = static::createAuthenticatedClient($this->aMember('ROLE_ADMIN'));
        $client->request('POST', '/sw/delete', ['code' => self::encode($card->getCode())], [], self::REFERER);

        static::entityManager()->clear();
        $this->assertNotNull(static::entityManager()->find(SwipeCard::class, $card->getId()), 'A POST without CSRF token deleted the badge.');
    }

    /**
     * The forms of the profile page carry the token: the holder disables,
     * re-enables and pairs their badge.
     */
    public function testTheHolderManagesTheirBadgeWithTheToken(): void
    {
        static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());
        $client = static::createAuthenticatedClient($holder);
        $token = $client->getContainer()->get('security.csrf.token_manager')->getToken(SwipeCardController::CSRF_TOKEN_ID)->getValue();
        $client->getContainer()->get('session')->save();
        $form = ['code' => self::encode($card->getCode()), 'beneficiary' => $holder->getBeneficiary()->getId(), '_token' => $token];

        $client->request('POST', '/sw/disable', $form, [], self::REFERER);
        $this->assertFalse($this->reloaded($card)->getEnable());

        $client->request('POST', '/sw/enable', $form, [], self::REFERER);
        $this->assertTrue($this->reloaded($card)->getEnable());
    }

    /**
     * @setting DISPLAY_SWIPE_CARDS_SETTINGS=true
     */
    public function testTheProfilePageFormsCarryTheToken(): void
    {
        static::createClient();
        $holder = $this->aMember();
        $this->aBadge($holder->getBeneficiary());
        $client = static::createAuthenticatedClient($holder);

        $crawler = $client->request('GET', '/profile/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $forms = $crawler->filterXPath('//form[contains(@action, "/sw/")]');
        $this->assertGreaterThan(0, $forms->count());
        $this->assertSame($forms->count(), $crawler->filterXPath('//form[contains(@action, "/sw/")]//input[@name="_token"]')->count());
    }

    /**
     * The "lost badge" modal of the profile page disables the badge
     * (SWIPE-DISABLE-MODAL: it posted no beneficiary and answered 500).
     *
     * @setting DISPLAY_SWIPE_CARDS_SETTINGS=true
     */
    public function testTheHolderDisablesTheirLostBadgeFromTheProfilePage(): void
    {
        static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());
        $client = static::createAuthenticatedClient($holder);
        $crawler = $client->request('GET', '/profile/');

        $client->submit($crawler->filterXPath(sprintf('//div[@id="swipe_disable_%d"]//form', $card->getId()))->form(), [], self::REFERER);

        $this->assertFalse($this->reloaded($card)->getEnable());
    }

    /**
     * The badge forms themselves stay closed to anonymous visitors.
     *
     * @dataProvider badgeForms
     */
    public function testAnonymousVisitorCannotPostTheBadgeForms(string $path): void
    {
        $client = static::createClient();
        $client->request('POST', $path, [], [], self::REFERER);

        $this->assertLoginRequired($client);
    }

    /**
     * @return array<string, array{string}>
     */
    public function badgeForms(): array
    {
        return [
            'activate' => ['/sw/activate'],
            'enable' => ['/sw/enable'],
            'disable' => ['/sw/disable'],
            'delete' => ['/sw/delete'],
        ];
    }

    /**
     * /sw/in/{code} is public. A code that decodes to nothing ("!" is no
     * base64) or to "0" skipped the filter on the code, so the lookup
     * returned "the last enabled badge": with a single enabled badge in the
     * database, the visitor was logged in as its holder.
     *
     * @dataProvider codesThatDecodeToAnEmptyValue
     */
    public function testAnonymousVisitorIsNotLoggedInAsTheOnlyBadgeHolderWithAnEmptyCode(string $code): void
    {
        $client = static::createClient();
        $this->aBadge($this->aMember()->getBeneficiary());

        $client->request('GET', '/sw/in/' . urlencode($code));

        $this->assertNull(self::loggedInUsername($client), 'A code that names no badge opened a session.');
        $this->assertTrue($client->getResponse()->isRedirect('/'));
    }

    /**
     * With several enabled badges, the same request crashed (500) on a
     * public route.
     *
     * @dataProvider codesThatDecodeToAnEmptyValue
     */
    public function testAnEmptyCodeDoesNotCrashWhenSeveralBadgesAreEnabled(string $code): void
    {
        $client = static::createClient();
        $this->aBadge($this->aMember()->getBeneficiary());
        $this->aBadge($this->aMember()->getBeneficiary());

        $client->request('GET', '/sw/in/' . urlencode($code));

        $this->assertTrue($client->getResponse()->isRedirect('/'), sprintf('Got %d.', $client->getResponse()->getStatusCode()));
        $this->assertNull(self::loggedInUsername($client));
    }

    /**
     * @return array<string, array{string}>
     */
    public function codesThatDecodeToAnEmptyValue(): array
    {
        return [
            'not base64, decodes to an empty string' => ['!'],
            'decodes to "0", which PHP holds for empty' => [self::encode('0')],
        ];
    }

    /**
     * The legitimate journey: a member pairs a badge with their own account,
     * then logs in with its QR code.
     */
    public function testAMemberPairsTheirOwnBadgeThenLogsInWithIt(): void
    {
        static::createClient();
        $holder = $this->aMember();
        $this->aBadge($this->aMember()->getBeneficiary());
        $client = static::createAuthenticatedClient($holder);

        $client->request('POST', '/sw/activate', [
            'code' => self::ean13('200000000042'),
            'beneficiary' => $holder->getBeneficiary()->getId(),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $card = static::entityManager()->getRepository(SwipeCard::class)->findOneBy(['code' => '200000000042']);
        $this->assertNotNull($card, 'The member could not pair their own badge.');
        $this->assertSame($holder->getBeneficiary()->getId(), $card->getBeneficiary()->getId());
        $this->assertTrue($card->getEnable());

        $visitor = static::createClient();
        $visitor->request('GET', '/sw/in/' . urlencode(self::encode('200000000042')));

        $this->assertSame($holder->getUsername(), self::loggedInUsername($visitor));
    }

    /**
     * A disabled badge opens no session.
     */
    public function testADisabledBadgeDoesNotLogIn(): void
    {
        $client = static::createClient();
        $card = $this->aBadge($this->aMember()->getBeneficiary(), false);

        $client->request('GET', '/sw/in/' . urlencode(self::encode($card->getCode())));

        $this->assertNull(self::loggedInUsername($client));
    }

    /**
     * The beneficiary of the pairing form was not checked against the
     * logged-in user, so a member paired a badge of their choice with the
     * account of another member, and /sw/in/{code} then logged them in as
     * that member, with their roles.
     */
    public function testAMemberCannotPairABadgeWithTheAccountOfAnotherMember(): void
    {
        static::createClient();
        $victim = $this->aMember('ROLE_ADMIN');
        $client = static::createAuthenticatedClient($this->aMember());

        $client->request('POST', '/sw/activate', [
            'code' => self::ean13('200000000042'),
            'beneficiary' => $victim->getBeneficiary()->getId(),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $status = $client->getResponse()->getStatusCode();

        $visitor = static::createClient();
        $visitor->request('GET', '/sw/in/' . urlencode(self::encode('200000000042')));
        $this->assertNull(self::loggedInUsername($visitor), 'The badge opened a session as the other member.');
        $this->assertSame(0, static::entityManager()->getRepository(SwipeCard::class)->count(['code' => '200000000042']), 'A member paired a badge with the account of another member.');
        $this->assertSame(403, $status);
    }

    /**
     * Nor with the account of the other beneficiary of their own
     * membership, who logs in with their own roles.
     */
    public function testAMemberCannotPairABadgeWithTheOtherBeneficiaryOfTheirMembership(): void
    {
        static::createClient();
        $membership = static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()))
                ->withBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()))
                ->build()
        );
        $main = $membership->getMainBeneficiary();
        $other = $membership->getBeneficiaries()->filter(static function (Beneficiary $beneficiary) use ($main) {
            return $beneficiary !== $main;
        })->first();
        $client = static::createAuthenticatedClient($main->getUser());

        $client->request('POST', '/sw/activate', [
            'code' => self::ean13('200000000042'),
            'beneficiary' => $other->getId(),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $this->assertSame(0, static::entityManager()->getRepository(SwipeCard::class)->count(['code' => '200000000042']), 'A member paired a badge with the other beneficiary of their membership.');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * The member page lets user managers and admins pair a badge with the
     * account of a member.
     *
     * @dataProvider rolesThatManageTheBadgesOfMembers
     */
    public function testAManagerPairsABadgeWithTheAccountOfAMember(string $role): void
    {
        static::createClient();
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($this->aMember($role));

        $client->request('POST', '/sw/activate', [
            'code' => self::ean13('200000000042'),
            'beneficiary' => $member->getBeneficiary()->getId(),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $card = static::entityManager()->getRepository(SwipeCard::class)->findOneBy(['code' => '200000000042']);
        $this->assertNotNull($card);
        $this->assertSame($member->getBeneficiary()->getId(), $card->getBeneficiary()->getId());
    }

    /**
     * @return array<string, array{string}>
     */
    public function rolesThatManageTheBadgesOfMembers(): array
    {
        return ['user manager' => ['ROLE_USER_MANAGER'], 'admin' => ['ROLE_ADMIN']];
    }

    /**
     * A beneficiary that does not exist crashed the pairing (500).
     */
    public function testPairingABadgeWithAnUnknownBeneficiaryIsNotFound(): void
    {
        static::createClient();
        $client = static::createAuthenticatedClient($this->aMember());

        $client->request('POST', '/sw/activate', [
            'code' => self::ean13('200000000042'),
            'beneficiary' => 999999999,
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $this->assertSame(404, $client->getResponse()->getStatusCode());
        $this->assertSame(0, static::entityManager()->getRepository(SwipeCard::class)->count(['code' => '200000000042']));
    }

    /**
     * The neighbours of the pairing form: a member neither disables,
     * re-enables nor deletes the badge of another member, whichever
     * beneficiary the form names.
     *
     * @dataProvider beneficiariesNamedByTheForm
     */
    public function testAMemberCannotDisableTheBadgeOfAnotherMember(bool $namesTheHolder): void
    {
        static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary());
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);

        $client->request('POST', '/sw/disable', [
            'code' => self::encode($card->getCode()),
            'beneficiary' => ($namesTheHolder ? $holder : $member)->getBeneficiary()->getId(),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertTrue($this->reloaded($card)->getEnable(), 'A member disabled the badge of another member.');
    }

    /**
     * @dataProvider beneficiariesNamedByTheForm
     */
    public function testAMemberCannotEnableTheBadgeOfAnotherMember(bool $namesTheHolder): void
    {
        static::createClient();
        $holder = $this->aMember();
        $card = $this->aBadge($holder->getBeneficiary(), false);
        $member = $this->aMember();
        $client = static::createAuthenticatedClient($member);

        $client->request('POST', '/sw/enable', [
            'code' => self::encode($card->getCode()),
            'beneficiary' => ($namesTheHolder ? $holder : $member)->getBeneficiary()->getId(),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertFalse($this->reloaded($card)->getEnable(), 'A member enabled the badge of another member.');
    }

    /**
     * @return array<string, array{bool}>
     */
    public function beneficiariesNamedByTheForm(): array
    {
        return ['the holder of the badge' => [true], 'the member themselves' => [false]];
    }

    /**
     * A member does not move their own disabled badge to another account by
     * naming another beneficiary when re-enabling it.
     */
    public function testAMemberCannotEnableTheirBadgeForAnotherMember(): void
    {
        static::createClient();
        $member = $this->aMember();
        $card = $this->aBadge($member->getBeneficiary(), false);
        $other = $this->aMember();
        $client = static::createAuthenticatedClient($member);

        $client->request('POST', '/sw/enable', [
            'code' => self::encode($card->getCode()),
            'beneficiary' => $other->getBeneficiary()->getId(),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $card = $this->reloaded($card);
        $this->assertFalse($card->getEnable());
        $this->assertSame($member->getBeneficiary()->getId(), $card->getBeneficiary()->getId());
    }

    public function testAMemberCannotDeleteABadge(): void
    {
        static::createClient();
        $member = $this->aMember();
        $card = $this->aBadge($member->getBeneficiary());
        $client = static::createAuthenticatedClient($member);

        $client->request('POST', '/sw/delete', [
            'code' => self::encode($card->getCode()),
            '_token' => self::csrfToken($client),
        ], [], self::REFERER);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        static::entityManager()->clear();
        $this->assertNotNull(static::entityManager()->find(SwipeCard::class, $card->getId()));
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

    private function aBadge(Beneficiary $holder, bool $enabled = true): SwipeCard
    {
        $card = new SwipeCard();
        $card->setBeneficiary($holder);
        $card->setCode('20000000' . str_pad((string) $holder->getId(), 4, '0', STR_PAD_LEFT));
        $card->setNumber(1);
        $card->setEnable($enabled);

        return static::persist($card);
    }

    private function reloaded(SwipeCard $card): SwipeCard
    {
        $em = static::entityManager();
        $em->clear();

        return $em->find(SwipeCard::class, $card->getId());
    }

    /**
     * The token the badge forms of the profile page carry.
     */
    private static function csrfToken(KernelBrowser $client): string
    {
        $token = $client->getContainer()->get('security.csrf.token_manager')->getToken(SwipeCardController::CSRF_TOKEN_ID)->getValue();
        $client->getContainer()->get('session')->save();

        return $token;
    }

    /**
     * Who the session of the client belongs to after its last request, null
     * for an anonymous visitor.
     */
    private static function loggedInUsername(KernelBrowser $client): ?string
    {
        $token = $client->getContainer()->get('session')->get('_security_main');

        return null === $token ? null : unserialize($token)->getUsername();
    }

    private function assertLoginRequired(KernelBrowser $client): void
    {
        $this->assertTrue($client->getResponse()->isRedirect('http://localhost/login'));
    }

    /**
     * A 12-digit badge code with its EAN-13 check digit, as a reader sends it.
     */
    private static function ean13(string $code): string
    {
        foreach (range(0, 9) as $digit) {
            if (SwipeCard::checkEAN13($code . $digit)) {
                return $code . $digit;
            }
        }

        throw new \LogicException(sprintf('No EAN-13 check digit for %s.', $code));
    }

    /**
     * The code as it appears in badge URLs and forms.
     */
    private static function encode(string $code): string
    {
        return (new SwipeCardHelper(self::SWIPE_CARD_SECRET))->vigenereEncode($code);
    }
}
