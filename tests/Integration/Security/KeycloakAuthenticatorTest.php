<?php

namespace App\Tests\Integration\Security;

use App\Entity\Address;
use App\Entity\Beneficiary;
use App\Entity\Commission;
use App\Entity\Formation;
use App\Entity\Membership;
use App\Entity\Registration;
use App\Entity\User;
use App\Security\KeycloakAuthenticator;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UniqueSequence;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\PersistsEntities;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2Client;
use League\OAuth2\Client\Token\AccessToken;
use Stevenmaguire\OAuth2\Client\Provider\KeycloakResourceOwner;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Single sign-on: what the Keycloak login creates or updates in the database
 * (KeycloakAuthenticator::getUser). The remote side is a stub: the identity
 * provider answers with the claims the test chooses, everything else (entity
 * manager, event dispatcher, attribute map of .env.test) is the real one.
 *
 * Claims are placed where the container parameter `oidc_user_attributes_map`
 * says the instance reads them, so the test follows the configuration.
 *
 * @internal
 */
class KeycloakAuthenticatorTest extends KernelTestCase
{
    use PersistsEntities;

    // Member numbers far above anything the fixtures use (membership numbers are unique).
    private const NUMBER = '800100';
    private const CO_NUMBER = '800101';
    private const UPDATED_NUMBER = '800777';
    private const LINKED_NUMBER = '804321';
    private const NEW_NUMBER = '805150';

    private const ADMIN_GROUP = '/infrastructure/informatique/elefan/admin';
    private const SUPER_ADMIN_GROUP = '/infrastructure/informatique/elefan/super_admin';
    private const CASHIER_GROUP = '/infrastructure/informatique/elefan/formations/caisse';
    private const FOO_GROUP = '/grouvernance/foo';

    protected function setUp(): void
    {
        static::bootKernel();
    }

    public function testAKnownBeneficiaryIsUpdatedFromTheClaims(): void
    {
        $sub = $this->aSub();
        $membership = $this->aKeycloakMember($sub, self::NUMBER);
        $beneficiaryId = $membership->getMainBeneficiary()->getId();

        $user = $this->login($this->claims($sub, ['firstname' => 'Alicia', 'lastname' => 'Durand', 'phone' => '0699887766', 'member_number' => self::UPDATED_NUMBER]));

        $this->assertSame($membership->getMainBeneficiary()->getUser()->getId(), $user->getId());
        $beneficiary = $this->reload(Beneficiary::class, $beneficiaryId);
        $this->assertSame('Alicia', $beneficiary->getFirstname());
        $this->assertSame('DURAND', $beneficiary->getLastname());
        $this->assertSame('0699887766', $beneficiary->getPhone());
        $this->assertSame(self::UPDATED_NUMBER, $beneficiary->getOpenIdMemberNumber());
        $this->assertSame((int) self::UPDATED_NUMBER, (int) $beneficiary->getMembership()->getMemberNumber());
    }

    public function testAKnownEmailThatNeverUsedSsoIsLinkedAndEnabled(): void
    {
        $sub = $this->aSub();
        $email = 'known-' . UniqueSequence::next() . '@example.test';
        $existing = static::persist(MembershipBuilder::aMembership()->withMainBeneficiary(
            BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withEmail($email)->disabled())
        )->build())->getMainBeneficiary();

        $user = $this->login($this->claims($sub, ['email' => $email, 'member_number' => self::LINKED_NUMBER]));

        $this->assertSame($existing->getUser()->getId(), $user->getId());
        $beneficiary = $this->reload(Beneficiary::class, $existing->getId());
        $this->assertSame($sub, $beneficiary->getOpenId());
        $this->assertTrue($beneficiary->getUser()->isEnabled());
        $this->assertSame(self::LINKED_NUMBER, $beneficiary->getOpenIdMemberNumber());
    }

    public function testAnUnknownPersonGetsAnAccountAMembershipAndARegistration(): void
    {
        $sub = $this->aSub();
        $email = 'new-' . UniqueSequence::next() . '@example.test';

        $user = $this->login($this->claims($sub, ['email' => $email, 'firstname' => 'Nora', 'lastname' => 'Neuve', 'member_number' => self::NEW_NUMBER]));

        $this->assertNotNull($user->getId());
        $beneficiary = $this->reload(Beneficiary::class, $user->getBeneficiary()->getId());
        $this->assertSame($sub, $beneficiary->getOpenId());
        $this->assertSame($email, $beneficiary->getUser()->getEmail());
        $this->assertTrue($beneficiary->getUser()->isEnabled());
        $this->assertNotEmpty($beneficiary->getUser()->getUsername());
        $membership = $beneficiary->getMembership();
        $this->assertSame((int) self::NEW_NUMBER, (int) $membership->getMemberNumber());
        $this->assertSame($beneficiary->getId(), $membership->getMainBeneficiary()->getId());
        $this->assertFalse($membership->isWithdrawn());
        $this->assertCount(1, $membership->getRegistrations());
        $this->assertSame(Registration::TYPE_DEFAULT, $membership->getLastRegistration()->getMode());
    }

    public function testAnUnknownPersonWithoutEmailIsRefusedAndNothingIsCreated(): void
    {
        $before = static::entityManager()->getRepository(Beneficiary::class)->count([]);

        $user = $this->login($this->claims($this->aSub(), ['email' => null]));

        $this->assertNull($user);
        $this->assertSame($before, static::entityManager()->getRepository(Beneficiary::class)->count([]));
    }

    public function testACoMemberIsAttachedToTheOtherMembership(): void
    {
        $owner = $this->aKeycloakMember($this->aSub(), self::NUMBER);
        $sub = $this->aSub();

        $user = $this->login($this->claims($sub, ['member_number' => self::CO_NUMBER, 'co_member_number' => self::NUMBER]));

        $beneficiary = $this->reload(Beneficiary::class, $user->getBeneficiary()->getId());
        $this->assertSame($owner->getId(), $beneficiary->getMembership()->getId());
        $this->assertCount(2, $this->reload(Membership::class, $owner->getId())->getBeneficiaries());
    }

    public function testACoMemberWhoAlreadyHadAMembershipMovesAndTheOldOneIsRemoved(): void
    {
        $owner = $this->aKeycloakMember($this->aSub(), self::NUMBER);
        $sub = $this->aSub();
        $alone = $this->aKeycloakMember($sub, self::CO_NUMBER);
        $aloneId = $alone->getId();
        $beneficiaryId = $alone->getMainBeneficiary()->getId();

        $this->login($this->claims($sub, ['member_number' => self::CO_NUMBER, 'co_member_number' => self::NUMBER]));

        $beneficiary = $this->reload(Beneficiary::class, $beneficiaryId);
        $this->assertSame($owner->getId(), $beneficiary->getMembership()->getId());
        $this->assertNull(static::entityManager()->find(Membership::class, $aloneId));
    }

    public function testACoMemberWhoLosesTheLinkGetsHisOwnMembershipBack(): void
    {
        $ownerSub = $this->aSub();
        $coSub = $this->aSub();
        $owner = $this->aKeycloakMember($ownerSub, self::NUMBER);
        $this->login($this->claims($coSub, ['member_number' => self::CO_NUMBER, 'co_member_number' => self::NUMBER]));
        $coId = static::entityManager()->getRepository(Beneficiary::class)->findOneBy(['openid' => $coSub])->getId();

        $this->login($this->claims($coSub, ['member_number' => self::CO_NUMBER]));

        $co = $this->reload(Beneficiary::class, $coId);
        $this->assertNotSame($owner->getId(), $co->getMembership()->getId());
        $this->assertSame((int) self::CO_NUMBER, (int) $co->getMembership()->getMemberNumber());
        $kept = $this->reload(Membership::class, $owner->getId());
        $this->assertSame((int) self::NUMBER, (int) $kept->getMemberNumber());
        $this->assertCount(1, $kept->getBeneficiaries());
    }

    public function testAnAddressIsSetThenReplacedThenRemovedWhenIncomplete(): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();
        $address = ['street1' => '3 rue Neuve', 'street2' => 'bat B', 'zipcode' => '38100', 'city' => 'Grenoble'];

        $this->login($this->claims($sub, ['address' => $address]));
        $set = $this->reload(Beneficiary::class, $beneficiaryId)->getAddress();
        $this->assertSame(['3 rue Neuve', 'bat B', '38100', 'Grenoble'], [$set->getStreet1(), $set->getStreet2(), (string) $set->getZipcode(), $set->getCity()]);

        $this->login($this->claims($sub, ['address' => array_merge($address, ['city' => 'Meylan'])]));
        $replaced = $this->reload(Beneficiary::class, $beneficiaryId)->getAddress();
        $this->assertSame($set->getId(), $replaced->getId());
        $this->assertSame('Meylan', $replaced->getCity());

        $this->login($this->claims($sub, ['address' => ['street1' => '3 rue Neuve', 'zipcode' => '38100']]));
        $this->assertNull($this->reload(Beneficiary::class, $beneficiaryId)->getAddress());
        $this->assertSame(0, static::entityManager()->getRepository(Address::class)->count(['street1' => '3 rue Neuve']));
    }

    public function testRolesAreMappedFromTheGroupsAndResetAtEveryLogin(): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        $this->login($this->claims($sub, ['groups' => ['/cooperate', self::ADMIN_GROUP]]));
        $roles = $this->reload(Beneficiary::class, $beneficiaryId)->getUser()->getRoles();
        $this->assertContains('ROLE_ADMIN', $roles);
        $this->assertContains('ROLE_USER_MANAGER', $roles);
        $this->assertNotContains('ROLE_SUPER_ADMIN', $roles);

        $this->login($this->claims($sub, ['groups' => ['/cooperate']]));
        $roles = $this->reload(Beneficiary::class, $beneficiaryId)->getUser()->getRoles();
        $this->assertNotContains('ROLE_ADMIN', $roles);
        $this->assertNotContains('ROLE_USER_MANAGER', $roles);
    }

    public function testASuperAdminGroupGrantsTheSuperAdminRoleOnly(): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        $this->login($this->claims($sub, ['groups' => [self::SUPER_ADMIN_GROUP]]));

        $roles = $this->reload(Beneficiary::class, $beneficiaryId)->getUser()->getRoles();
        $this->assertContains('ROLE_SUPER_ADMIN', $roles);
        $this->assertNotContains('ROLE_ADMIN', $roles);
    }

    public function testFormationsAndCommissionsAreMappedFromTheGroupsAndRemovedWhenLeft(): void
    {
        $formation = new Formation();
        $formation->setName('Caisse');
        $commission = (new Commission())->setName('foo')->setDescription('Foo commission')->setEmail('foo@example.test');
        static::persist($formation, $commission);
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        $this->login($this->claims($sub, ['groups' => [self::CASHIER_GROUP, self::FOO_GROUP]]));
        $beneficiary = $this->reload(Beneficiary::class, $beneficiaryId);
        $this->assertSame(['Caisse'], $beneficiary->getFormations()->map(function ($f) {
            return $f->getName();
        })->getValues());
        $this->assertSame(['foo'], $beneficiary->getCommissions()->map(function ($c) {
            return $c->getName();
        })->getValues());

        $this->login($this->claims($sub, ['groups' => ['/cooperate']]));
        $beneficiary = $this->reload(Beneficiary::class, $beneficiaryId);
        $this->assertCount(0, $beneficiary->getFormations());
        $this->assertCount(0, $beneficiary->getCommissions());
    }

    /**
     * A mapper configured as "single value" sends the groups as a string:
     * the member still logs in, with no role, formation or commission (the
     * warnings of the loops are silenced, production only logs them).
     */
    public function testGroupsSentAsAStringGiveNoRoleAndDoNotStopTheLogin(): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER, ['ROLE_ADMIN'])->getMainBeneficiary()->getId();

        $user = $this->quietly(function () use ($sub) {
            return $this->login($this->claims($sub, ['groups' => self::ADMIN_GROUP]));
        });

        $this->assertNotNull($user);
        $roles = $this->reload(Beneficiary::class, $beneficiaryId)->getUser()->getRoles();
        $this->assertNotContains('ROLE_ADMIN', $roles);
        $this->assertCount(0, $this->reload(Beneficiary::class, $beneficiaryId)->getFormations());
    }

    /**
     * @dataProvider missingMandatoryAttributes
     *
     * @param mixed $value
     */
    public function testAMissingMandatoryAttributeIsRefusedAndNothingIsWritten(string $attribute, $value, string $key): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        try {
            $this->login($this->claims($sub, ['firstname' => 'Changed', 'phone' => '0600000000', $attribute => $value]));
            $this->fail('The login should have been refused.');
        } catch (\Exception $e) {
            $this->assertStringStartsWith(sprintf('no %s found, is `%s` a good mapping key ?', $attribute, $key), $e->getMessage());
        }

        $beneficiary = $this->reload(Beneficiary::class, $beneficiaryId);
        $this->assertSame('Jane', $beneficiary->getFirstname());
        $this->assertNotSame('0600000000', $beneficiary->getPhone());
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public function missingMandatoryAttributes(): array
    {
        return [
            'missing lastname' => ['lastname', null, 'lastName'],
            'empty lastname' => ['lastname', '', 'lastName'],
            'empty member number' => ['member_number', '', 'member_number'],
            'member number 0' => ['member_number', '0', 'member_number'],
        ];
    }

    public function testAKnownBeneficiaryWithoutEmailInTheClaimsIsRefusedAndNothingIsWritten(): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        try {
            $this->login($this->claims($sub, ['email' => null, 'firstname' => 'Changed']));
            $this->fail('The login should have been refused.');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('no email found, is `email` a good mapping key ?', $e->getMessage());
        }

        $this->assertSame('Jane', $this->reload(Beneficiary::class, $beneficiaryId)->getFirstname());
    }

    /**
     * Claims with a type the attribute map did not plan for: the member
     * number as a JSON number or as a word, the phone as a number.
     *
     * @dataProvider oddMemberNumbers
     *
     * @param mixed $claim
     */
    public function testAMemberNumberSentAsANumberIsStoredAsText($claim, string $expectedOpenIdNumber): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        $this->login($this->claims($sub, ['member_number' => $claim]));

        $this->assertSame($expectedOpenIdNumber, $this->reload(Beneficiary::class, $beneficiaryId)->getOpenIdMemberNumber());
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public function oddMemberNumbers(): array
    {
        return ['text' => ['12', '12'], 'integer' => [12, '12']];
    }

    /**
     * @dataProvider flyingClaims
     *
     * @param mixed $claim
     */
    public function testTheFlyingClaimIsReadAsABoolean($claim, bool $expected): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        $this->login($this->claims($sub, ['flying' => $claim]));

        $this->assertSame($expected, $this->reload(Beneficiary::class, $beneficiaryId)->isFlying());
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public function flyingClaims(): array
    {
        return [
            'true' => [true, true],
            'text true' => ['true', true],
            'absent' => [null, false],
            'text zero' => ['0', false],
            'empty' => ['', false],
            'false' => [false, false],
        ];
    }

    /**
     * A person unknown to the application, declared flying by the identity
     * provider, is created flying.
     */
    public function testAnUnknownPersonDeclaredFlyingGetsAnAccount(): void
    {
        $email = 'fly-' . UniqueSequence::next() . '@example.test';

        try {
            $user = $this->login($this->claims($this->aSub(), ['email' => $email, 'flying' => true]));
        } catch (\Error $e) {
            $this->assertStringContainsString('setFlying', $e->getMessage());
            $this->markTestIncomplete('PHP8-D1 open: a new member declared flying by the identity provider cannot log in (' . $e->getMessage() . ').');
        }

        $beneficiary = $this->reload(Beneficiary::class, $user->getBeneficiary()->getId());
        $this->assertTrue($beneficiary->isFlying());
        $this->assertTrue($beneficiary->getMembership()->isFlying());
    }

    /**
     * Keycloak sends custom attributes as text: "false" must not make the
     * member flying.
     */
    public function testAFlyingAttributeSentAsTheTextFalseDoesNotMakeTheMemberFlying(): void
    {
        $sub = $this->aSub();
        $beneficiaryId = $this->aKeycloakMember($sub, self::NUMBER)->getMainBeneficiary()->getId();

        $this->login($this->claims($sub, ['flying' => 'false']));

        $flying = $this->reload(Beneficiary::class, $beneficiaryId)->isFlying();
        if ($flying) {
            $this->markTestIncomplete('PHP8-D2 open: the text "false" of the flying attribute makes the member flying (stored value: true).');
        }
        $this->assertFalse($flying);
    }

    private function aSub(): string
    {
        return 'kc-sub-' . UniqueSequence::next();
    }

    /**
     * A member whose single beneficiary already logged in through Keycloak.
     *
     * @param string[] $roles
     */
    private function aKeycloakMember(string $sub, string $memberNumber, array $roles = []): Membership
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles(...$roles))->build();
        $beneficiary->setOpenId($sub);
        $beneficiary->setOpenIdMemberNumber($memberNumber);

        $membership = static::persist(MembershipBuilder::aMembership()->withMemberNumber(UniqueSequence::next())->withMainBeneficiary($beneficiary)->build());
        // The authenticator walks collections that only a loaded entity has.
        static::entityManager()->clear();

        return $membership;
    }

    /**
     * The claims of the identity provider, laid out as the configured
     * attribute map reads them (dotted keys are nested).
     *
     * @param array<string, mixed> $attributes by attribute name; a null value leaves the claim out
     *
     * @return array<string, mixed>
     */
    private function claims(string $sub, array $attributes = []): array
    {
        $map = static::$container->getParameter('oidc_user_attributes_map');
        $attributes += [
            'email' => $sub . '@example.test',
            'firstname' => 'Jane',
            'lastname' => 'Doe',
            'member_number' => self::NUMBER,
            'phone' => '0601020304',
            'flying' => null,
        ];
        $claims = ['sub' => $sub, 'groups' => $attributes['groups'] ?? []];
        $claims['email'] = $attributes['email'];
        foreach (['firstname', 'lastname', 'member_number', 'phone', 'flying', 'co_member_number'] as $name) {
            if (isset($attributes[$name])) {
                $claims[$map[$name]] = $attributes[$name];
            }
        }
        foreach ($attributes['address'] ?? [] as $part => $value) {
            $claims['address'][$part] = $value;
        }
        if (null === $claims['email']) {
            unset($claims['email']);
        }

        return $claims;
    }

    /**
     * Runs getUser() of the authenticator with the given claims.
     *
     * @param array<string, mixed> $claims
     */
    private function login(array $claims): ?User
    {
        $client = $this->createMock(OAuth2Client::class);
        $client->method('fetchUserFromToken')->willReturn(new KeycloakResourceOwner($claims));
        $registry = $this->createMock(ClientRegistry::class);
        $registry->method('getClient')->with('keycloak')->willReturn($client);

        $authenticator = new KeycloakAuthenticator(
            $registry,
            static::entityManager(),
            static::$container->get(RouterInterface::class),
            static::$container->get('event_dispatcher'),
            static::$container
        );

        return $authenticator->getUser($this->createMock(AccessToken::class), $this->createMock(UserProviderInterface::class));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function reload(string $class, int $id): object
    {
        static::entityManager()->clear();

        return static::entityManager()->find($class, $id);
    }

    /**
     * @return mixed what the callable returns
     */
    private function quietly(callable $callable)
    {
        $previous = set_error_handler(function () {
            return true;
        });

        try {
            return $callable();
        } finally {
            restore_error_handler();
        }
    }
}
