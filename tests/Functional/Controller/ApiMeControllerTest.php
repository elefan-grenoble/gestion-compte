<?php

namespace App\Tests\Functional\Controller;

use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\ApiRequests;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;

/**
 * GET /api/v1/me: who the token belongs to.
 *
 * @internal
 */
class ApiMeControllerTest extends FunctionalTestCase
{
    use ApiRequests;

    private const PATH = '/api/v1/me';

    public function testTheUserOfTheTokenIsDescribed(): void
    {
        $client = static::createClient();
        $membership = static::persist(
            MembershipBuilder::aMembership()
                ->withMemberNumber(4242)
                ->frozen()
                ->withMainBeneficiary(
                    BeneficiaryBuilder::aBeneficiary()->withUser(
                        UserBuilder::aUser()->withUsername('camille')->withEmail('camille@example.test')->withRoles('ROLE_SHIFT_MANAGER')
                    )
                )
                ->build()
        );
        $user = $membership->getMainBeneficiary()->getUser();
        $token = $this->aTokenFor($user);

        $body = $this->get($client, $token, self::PATH);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), $client->getResponse()->getContent());
        $this->assertSame($user->getId(), $body['userId']);
        $this->assertSame('camille', $body['username']);
        $this->assertSame('camille@example.test', $body['email']);
        $this->assertContains('ROLE_SHIFT_MANAGER', $body['roles']);
        $this->assertContains('ROLE_USER', $body['roles']);
        $this->assertSame($membership->getMainBeneficiary()->getId(), $body['beneficiary']['id']);
        $this->assertSame($membership->getMainBeneficiary()->getFirstname(), $body['beneficiary']['firstname']);
        $this->assertSame($membership->getMainBeneficiary()->getLastname(), $body['beneficiary']['lastname']);
        $this->assertSame(
            ['memberNumber' => 4242, 'withdrawn' => false, 'frozen' => true],
            $body['membership'],
            'The member number is an integer, as the documentation says'
        );
    }

    public function testTwoMembersOfTheSameMembershipEachSeeTheirOwnBeneficiary(): void
    {
        $client = static::createClient();
        $other = BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles('ROLE_USER'));
        $membership = static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles('ROLE_USER')))
                ->withBeneficiary($other)
                ->build()
        );
        $second = null;
        foreach ($membership->getBeneficiaries() as $beneficiary) {
            if ($beneficiary !== $membership->getMainBeneficiary()) {
                $second = $beneficiary;
            }
        }
        $token = $this->aTokenFor($second->getUser());

        $body = $this->get($client, $token, self::PATH);

        $this->assertSame($second->getId(), $body['beneficiary']['id']);
        $this->assertSame((int) $membership->getMemberNumber(), $body['membership']['memberNumber']);
    }

    public function testAnAccountWithoutMembershipHasNullBeneficiaryAndMembership(): void
    {
        $client = static::createClient();
        $user = static::persist(UserBuilder::aUser()->withRoles('ROLE_USER')->build());
        $token = $this->aTokenFor($user);

        $body = $this->get($client, $token, self::PATH);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), $client->getResponse()->getContent());
        $this->assertNull($body['beneficiary']);
        $this->assertNull($body['membership']);
    }

    public function testWithoutATokenTheApiIsClosed(): void
    {
        $client = static::createClient();

        $client->request('GET', self::PATH);

        $this->assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testTheSessionCookieDoesNotOpenTheApi(): void
    {
        static::createClient();
        $client = static::createAuthenticatedClient($this->aUser('ROLE_USER'));

        $client->request('GET', self::PATH);

        $this->assertSame(401, $client->getResponse()->getStatusCode());
    }
}
