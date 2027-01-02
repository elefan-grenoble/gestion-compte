<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;

/**
 * Editing, promoting and deleting the beneficiaries of a membership, and the
 * "find my member number" search by first name.
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class BeneficiaryControllerTest extends FunctionalTestCase
{
    use ShiftScenarios;

    public function testAnAdminEditsABeneficiaryAndEmptyOptionalFieldsAreAccepted(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $second->setPhone('0612345678');
        static::persist($second);
        $formation = new Formation();
        $formation->setName('Cashier');
        static::persist($formation);
        static::logIn($client, $this->anAdmin());

        $this->postEdit($client, $second, ['firstname' => 'Renamed', 'phone' => '', 'formations' => [(string) $formation->getId()]]);

        $this->assertTrue($client->getResponse()->isRedirect(sprintf('/member/%d/show', $membership->getMemberNumber())), 'Answered ' . $client->getResponse()->getStatusCode());
        $this->assertSame(['Mise à jour effectuée'], static::flashes($client)['success'] ?? []);
        $reloaded = static::reloaded($second);
        $this->assertSame('Renamed', $reloaded->getFirstname());
        $this->assertEmpty($reloaded->getPhone(), 'An empty phone clears it.');
        $this->assertSame(['Cashier'], $reloaded->getFormations()->map(function (Formation $f) {
            return $f->getName();
        })->toArray());
    }

    public function testEmptyingTheFormationsRemovesThemFromTheBeneficiary(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $formation = new Formation();
        $formation->setName('Cashier');
        $second->addFormation($formation);
        static::persist($formation, $second);
        static::logIn($client, $this->anAdmin());

        $this->postEdit($client, $second, ['formations' => []]);

        $this->assertSame(['Mise à jour effectuée'], static::flashes($client)['success'] ?? []);
        $this->assertCount(0, static::reloaded($second)->getFormations());
    }

    public function testAnInvalidEditChangesNothing(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $name = $second->getFirstname();
        static::logIn($client, $this->anAdmin());

        $this->postEdit($client, $second, ['firstname' => '', 'user' => ['email' => 'not-an-email']]);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'The form is shown again.');
        $this->assertSame($name, static::reloaded($second)->getFirstname());
    }

    public function testAnAdminMakesAnotherBeneficiaryTheMainOne(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        static::logIn($client, $this->anAdmin());

        $client->request('GET', sprintf('/beneficiary/%d/set_main', $second->getId()));

        $this->assertSame(['Le changement de bénéficiaire principal a été effectué'], static::flashes($client)['success'] ?? []);
        $reloaded = static::reloaded($membership);
        $this->assertSame($second->getId(), $reloaded->getMainBeneficiary()->getId());
        $this->assertCount(2, $reloaded->getBeneficiaries());
    }

    public function testAMemberCannotMakeABeneficiaryOfAnotherMembershipMain(): void
    {
        $client = static::createClient();
        $other = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($other);
        $me = static::aMembership();
        static::logIn($client, $me->getMainBeneficiary()->getUser());

        $client->request('GET', sprintf('/beneficiary/%d/set_main', $second->getId()));

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertNotSame($second->getId(), static::reloaded($other)->getMainBeneficiary()->getId());
    }

    public function testAnAdminDeletesABeneficiary(): void
    {
        $client = static::createClient();
        $membership = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($membership);
        $id = $second->getId();
        static::logIn($client, $this->anAdmin());

        $client->request('DELETE', '/beneficiary/' . $id, ['form' => ['_token' => static::csrfToken($client, 'form')]]);

        $this->assertTrue($client->getResponse()->isRedirect(sprintf('/member/%d/show', $membership->getMemberNumber())));
        $this->assertNull(static::entityManager()->find(Beneficiary::class, $id));
        $this->assertCount(1, static::reloaded($membership)->getBeneficiaries());
    }

    public function testAnotherMembersBeneficiaryCannotBeDeleted(): void
    {
        $client = static::createClient();
        $other = $this->aMembershipOfTwo();
        $second = $this->secondBeneficiaryOf($other);
        $me = static::aMembership();
        static::logIn($client, $me->getMainBeneficiary()->getUser());

        $client->request('DELETE', '/beneficiary/' . $second->getId(), ['form' => ['_token' => static::csrfToken($client, 'form')]]);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertNotNull(static::entityManager()->find(Beneficiary::class, $second->getId()));
    }

    // --- find my member number ---------------------------------------------------

    public function testTheFirstNameSearchListsTheOpenMembersByMemberNumber(): void
    {
        $client = static::createClient();
        static::persist(
            $this->aMembershipNamed(5003, 'Alicia'),
            $this->aMembershipNamed(5001, 'Alina', true),
            $this->aMembershipNamed(5002, 'Alice'),
            $this->aMembershipNamed(5004, 'Bernard')
        );

        $client->request('POST', '/beneficiary/find_member_number', ['form' => ['firstname' => 'Ali', 'find' => '', '_token' => static::csrfToken($client, 'form')]]);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $content = $client->getResponse()->getContent();
        $this->assertStringNotContainsString('#5001', $content, 'A closed membership is not proposed.');
        $this->assertStringNotContainsString('#5004', $content, 'The first name must match.');
        $this->assertNotFalse(strpos($content, '#5002'));
        $this->assertLessThan(strpos($content, '#5003'), strpos($content, '#5002'), 'Ordered by member number.');
    }

    public function testTheFirstNameSearchTellsWhenNobodyMatches(): void
    {
        $client = static::createClient();

        $client->request('POST', '/beneficiary/find_member_number', ['form' => ['firstname' => 'Nobodyhere', 'find' => '', '_token' => static::csrfToken($client, 'form')]]);

        $this->assertStringContainsString('aucun résultats pour ce prénom', $client->getResponse()->getContent());
    }

    // --- helpers ---------------------------------------------------------------------

    private function aMembershipNamed(int $number, string $firstname, bool $withdrawn = false)
    {
        return MembershipBuilder::aMembership()
            ->withMemberNumber($number)
            ->withdrawn($withdrawn)
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named($firstname, 'Search')->withAddress())
            ->build()
        ;
    }

    private function aMembershipOfTwo()
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Main', 'Beneficiary')->withAddress())
                ->withBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Second', 'Beneficiary')->withAddress())
                ->build()
        );
    }

    private function secondBeneficiaryOf($membership): Beneficiary
    {
        return $membership->getBeneficiaries()->filter(function (Beneficiary $b) use ($membership) {
            return $b->getId() !== $membership->getMainBeneficiary()->getId();
        })->first();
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
     * @param array<string, mixed> $changes replaces fields of the form the page would submit as is
     * @param mixed                $client
     */
    private function postEdit($client, Beneficiary $beneficiary, array $changes): void
    {
        $b = static::entityManager()->find(Beneficiary::class, $beneficiary->getId());
        $fields = array_merge([
            'user' => ['email' => $b->getUser()->getEmail()],
            'lastname' => $b->getLastname(),
            'firstname' => $b->getFirstname(),
            'phone' => (string) $b->getPhone(),
            'address' => ['street1' => '2 rue du Test', 'street2' => '', 'zipcode' => '38000', 'city' => 'Grenoble'],
            'flying' => '0',
        ], $changes);
        $client->request('POST', sprintf('/beneficiary/%d/edit', $beneficiary->getId()), ['App_beneficiary' => $fields + ['_token' => static::csrfToken($client, 'App_beneficiary')]]);
    }
}
