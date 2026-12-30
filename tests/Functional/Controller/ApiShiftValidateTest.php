<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\ApiRequests;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\ShiftScenarios;

/**
 * POST /api/v1/shifts/{id}/validate: records the presence or the absence
 * of the shifter, with the effects of the application (time logs).
 *
 * @internal
 */
class ApiShiftValidateTest extends FunctionalTestCase
{
    use ApiRequests;
    use ShiftScenarios;

    public function testAShifterIsValidatedAndTheStateIsSaved(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($this->aBeneficiary())->startingAt(new \DateTime('yesterday 09:00')));

        $body = $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => true]);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), $client->getResponse()->getContent());
        $this->assertTrue($body['wasCarriedOut']);
        $this->assertTrue((bool) static::reloaded($shift)->getWasCarriedOut());
    }

    public function testAValidatedShiftCanBeInvalidated(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($this->aBeneficiary())->startingAt(new \DateTime('yesterday 09:00')));
        $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => true]);

        $body = $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => false]);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), $client->getResponse()->getContent());
        $this->assertFalse($body['wasCarriedOut']);
        $this->assertFalse((bool) static::reloaded($shift)->getWasCarriedOut());
    }

    public function testValidatingTwiceIsRefused(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($this->aBeneficiary())->startingAt(new \DateTime('yesterday 09:00')));
        $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => true]);

        $body = $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => true]);

        $this->assertSame(409, $client->getResponse()->getStatusCode());
        $this->assertSame('already_validated', $body['error']['code']);
    }

    public function testAnAbsenceCanBeRecordedOnAShiftNotValidatedYet(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($this->aBeneficiary())->startingAt(new \DateTime('yesterday 09:00')));

        $body = $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => false]);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), $client->getResponse()->getContent());
        $this->assertFalse($body['wasCarriedOut']);
    }

    public function testAShiftWithoutShifterCannotBeValidated(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift();

        $body = $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => true]);

        $this->assertSame(409, $client->getResponse()->getStatusCode());
        $this->assertSame('no_shifter', $body['error']['code']);
    }

    public function testAnInvalidValidateBodyOrAnUnknownShiftIsRefused(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($this->aBeneficiary()));

        foreach ([['wasCarriedOut' => 1], [], 'nope'] as $payload) {
            $body = $this->post($client, $token, $this->validate($shift), $payload);
            $this->assertSame(422, $client->getResponse()->getStatusCode());
            $this->assertSame('invalid_body', $body['error']['code']);
        }
        $body = $this->post($client, $token, '/api/v1/shifts/999999999/validate', ['wasCarriedOut' => true]);
        $this->assertSame(404, $client->getResponse()->getStatusCode());
    }

    /**
     * @dataProvider roles
     */
    public function testWithoutTheShiftManagerRoleTheWritesAreRefused(string $role): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser($role));
        $shift = $this->aShift(ShiftBuilder::aShift()->bookedBy($this->aBeneficiary()));

        $this->post($client, $token, $this->validate($shift), ['wasCarriedOut' => true]);
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * @return array<string, array{string}>
     */
    public function roles(): array
    {
        return ['member' => ['ROLE_USER'], 'user viewer' => ['ROLE_USER_VIEWER']];
    }

    public function testWithoutATokenTheWritesAreClosed(): void
    {
        $client = static::createClient();
        $shift = $this->aShift();

        $client->request('POST', $this->validate($shift), [], [], ['CONTENT_TYPE' => 'application/json'], '{"wasCarriedOut": true}');

        $this->assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testTheWritesAreNotReadable(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift();

        $this->get($client, $token, $this->validate($shift));

        $this->assertSame(405, $client->getResponse()->getStatusCode());
    }

    private function validate(Shift $shift): string
    {
        return '/api/v1/shifts/' . $shift->getId() . '/validate';
    }

    private function aShift(?ShiftBuilder $builder = null): Shift
    {
        $shift = ($builder ?? ShiftBuilder::aShift())->build();
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    private function aBeneficiary(): Beneficiary
    {
        return static::persist(MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary())->build())->getMainBeneficiary();
    }
}
