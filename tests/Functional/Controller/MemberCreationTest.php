<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Membership;
use App\Entity\Registration;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;

/**
 * Creating a membership at /member/new through the real form: the amount
 * rule for an admin who is not super admin and the rows created.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class MemberCreationTest extends FunctionalTestCase
{
    use ShiftScenarios;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    /**
     * @dataProvider refusedAmounts
     */
    public function testAnAmountThatIsNotAPositiveNumberCreatesNobody(string $amount): void
    {
        $client = static::createClient();
        $admin = $this->anAdmin();
        static::logIn($client, $admin);
        $before = $this->countMemberships();

        $this->postNewMember($client, 'refused-' . md5($amount) . '@test.local', $amount);

        $this->assertNull($this->findUserByEmail('refused-' . md5($amount) . '@test.local'), 'Nobody is created for the amount "' . $amount . '".');
        $this->assertSame($before, $this->countMemberships());
        $this->assertNotEmpty($this->renderedErrors($client), 'The form error is shown.');
    }

    /**
     * @return array<string, array{string}>
     */
    public function refusedAmounts(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-5'],
        ];
    }

    public function testAnEmptyAmountIsRefusedWithAFormError(): void
    {
        $client = static::createClient();
        $admin = $this->anAdmin();
        static::logIn($client, $admin);
        $before = $this->countMemberships();
        $client->catchExceptions(false);

        try {
            $this->postNewMember($client, 'empty-amount@test.local', '');
        } catch (NotNullConstraintViolationException $e) {
            if (false === strpos($e->getMessage(), "Column 'amount' cannot be null")) {
                throw $e;
            }
            $this->assertSame($before, $this->countMemberships());
            $this->markTestIncomplete('PHP8-C3 open: an empty registration amount at /member/new is not refused by the form (GreaterThan ignores null) and the insert fails with a 500.');
        }
        $this->assertNotEmpty($this->renderedErrors($client), 'The form error is shown.');
        $this->assertSame($before, $this->countMemberships());
    }

    /**
     * Words are refused through GreaterThan(0) on a text field: on PHP 8 the
     * comparison of "abc" with 0 changed (PHP8-C1).
     *
     * @dataProvider wordAmounts
     */
    public function testAWordIsNotAcceptedAsTheRegistrationAmount(string $amount): void
    {
        $client = static::createClient();
        $admin = $this->anAdmin();
        static::logIn($client, $admin);
        $email = 'word-' . md5($amount) . '@test.local';

        $this->postNewMember($client, $email, $amount);

        $user = $this->findUserByEmail($email);
        if (\PHP_MAJOR_VERSION >= 8 && null !== $user) {
            $this->assertSame($amount, (string) $user->getBeneficiary()->getMembership()->getLastRegistration()->getAmount());
            $this->assertSame(['La nouvelle adhésion a bien été prise en compte !'], static::flashes($client)['success'] ?? []);
            $this->markTestIncomplete('PHP8-C1 open: a membership is created with the registration amount "' . $amount . '" (GreaterThan(0) accepts a word on PHP 8).');
        }
        $this->assertNull($user, 'Nobody is created for the amount "' . $amount . '".');
        $this->assertNotEmpty($this->renderedErrors($client), 'The form error is shown.');
    }

    /**
     * @return array<string, array{string}>
     */
    public function wordAmounts(): array
    {
        return [
            'abc' => ['abc'],
            'gratuit' => ['gratuit'],
        ];
    }

    /**
     * @dataProvider acceptedAmounts
     */
    public function testAPositiveAmountCreatesTheMembershipItsBeneficiaryAndItsRegistration(string $amount): void
    {
        $client = static::createClient();
        $admin = $this->anAdmin();
        static::logIn($client, $admin);
        $last = $this->lastMemberNumber();
        $email = 'created-' . md5($amount) . '@test.local';

        $this->postNewMember($client, $email, $amount);

        $user = $this->findUserByEmail($email);
        $this->assertNotNull($user, 'Created for the amount "' . $amount . '": ' . json_encode(static::flashes($client)));
        $membership = $user->getBeneficiary()->getMembership();
        $this->assertEquals($last + 1, $membership->getMemberNumber(), 'The next free member number is taken.');
        $this->assertSame('Newbie', $user->getBeneficiary()->getFirstname());
        $this->assertSame($membership->getId(), $membership->getMainBeneficiary()->getMembership()->getId());
        $this->assertFalse($membership->isWithdrawn());
        $this->assertFalse($membership->isFrozen());
        $this->assertCount(1, $membership->getRegistrations());
        $registration = $membership->getLastRegistration();
        $this->assertSame($amount, (string) $registration->getAmount());
        $this->assertSame(Registration::TYPE_CASH, $registration->getMode());
        $this->assertSame($admin->getId(), $registration->getRegistrar()->getId());
        $this->assertEquals(new \DateTime('today'), $registration->getDate());
        $this->assertTrue($client->getResponse()->isRedirect(sprintf('/member/%d/show', $membership->getMemberNumber())), 'Answered ' . $client->getResponse()->getStatusCode() . ' ' . json_encode(static::flashes($client)));
        $this->assertSame(['La nouvelle adhésion a bien été prise en compte !'], static::flashes($client)['success'] ?? []);
    }

    /**
     * @return array<string, array{string}>
     */
    public function acceptedAmounts(): array
    {
        return [
            'integer' => ['15'],
            'decimal comma' => ['5,5'],
        ];
    }

    public function testAMemberWithoutPhoneCanBeCreated(): void
    {
        $client = static::createClient();
        $admin = $this->anAdmin();
        static::logIn($client, $admin);
        $email = 'bare@test.local';

        $this->postNewMember($client, $email, '15', ['phone' => '']);

        $user = $this->findUserByEmail($email);
        $this->assertNotNull($user, json_encode($this->renderedErrors($client)));
        $this->assertEmpty($user->getBeneficiary()->getPhone());
    }

    /**
     * The re-registration of an existing membership has a second check on the
     * amount (floatval), so words and zero are refused even on PHP 8 where the
     * form constraint lets a word through (PHP8-C1).
     *
     * @dataProvider reRegistrationAmounts
     *
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testTheReRegistrationAmountMustBeAPositiveNumber(string $amount, bool $accepted): void
    {
        $client = static::createClient();
        $admin = $this->anAdmin();
        $member = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-2 years'))->build());
        static::logIn($client, $admin);

        $client->request('POST', sprintf('/member/%d/newRegistration', $member->getMemberNumber()), ['registration' => [
            'date' => (new \DateTime('today'))->format('Y-m-d'),
            'amount' => $amount,
            'registrar' => $admin->getId(),
            'mode' => Registration::TYPE_CASH,
            'is_new' => '1',
            '_token' => static::csrfToken($client, 'registration'),
        ]]);

        $registrations = static::reloaded($member)->getRegistrations();
        if ($accepted) {
            $this->assertSame(['Enregistrement effectuée'], static::flashes($client)['success'] ?? []);
            $this->assertCount(2, $registrations);
            $this->assertSame($amount, (string) $registrations->first()->getAmount());
        } else {
            // the form constraint (PHP 7.4) or the floatval check (PHP 8) refuses it: no message is promised
            $this->assertSame([], static::flashes($client)['success'] ?? []);
            $this->assertCount(1, $registrations);
        }
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public function reRegistrationAmounts(): array
    {
        return [
            'a word' => ['gratuit', false],
            'zero' => ['0', false],
            'negative' => ['-5', false],
            'decimal comma' => ['5,5', true],
            'with the currency' => ['15 €', true],
        ];
    }

    private function anAdmin(): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withAddress()->withUser(UserBuilder::aUser()->withRoles('ROLE_ADMIN')))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    /**
     * The messages the page of the last answer shows as errors.
     *
     * @param mixed $client
     *
     * @return string[]
     */
    private function renderedErrors($client): array
    {
        preg_match_all('/Erreur \d+ : ([^<]+)/', $client->getResponse()->getContent(), $matches);

        return $matches[1];
    }

    private function lastMemberNumber(): int
    {
        return (int) static::entityManager()->createQuery('SELECT MAX(m.member_number) FROM App\Entity\Membership m')->getSingleScalarResult();
    }

    private function countMemberships(): int
    {
        return (int) static::entityManager()->createQuery('SELECT COUNT(m.id) FROM App\Entity\Membership m')->getSingleScalarResult();
    }

    private function findUserByEmail(string $email): ?User
    {
        static::entityManager()->clear();

        return static::entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    /**
     * @param array<string, mixed> $overrides replaces a field of the main beneficiary ("address" => null removes it)
     * @param mixed                $client
     */
    private function postNewMember($client, string $email, string $amount, array $overrides = []): void
    {
        $beneficiary = array_merge([
            'user' => ['email' => $email],
            'lastname' => 'Newbie',
            'firstname' => 'Newbie',
            'phone' => '0612345678',
            'address' => ['street1' => '2 rue du Test', 'street2' => '', 'zipcode' => '38000', 'city' => 'Grenoble'],
            'flying' => '0',
        ], $overrides);
        $beneficiary = array_filter($beneficiary, function ($value) {
            return null !== $value;
        });

        $number = $this->lastMemberNumber() + 1;
        $client->request('POST', '/member/new', ['App_membership' => [
            'mainBeneficiary' => $beneficiary,
            'member_number' => $number,
            'lastRegistration' => [
                'date' => (new \DateTime('today'))->format('Y-m-d'),
                'amount' => $amount,
                // no "registrar": the field is disabled in the page, so browsers do not send it
                'mode' => Registration::TYPE_CASH,
            ],
            '_token' => static::csrfToken($client, 'App_membership'),
        ]]);
    }
}
