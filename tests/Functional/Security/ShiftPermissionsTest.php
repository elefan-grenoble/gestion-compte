<?php

namespace App\Tests\Functional\Security;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\ShiftScenarios;

/**
 * The permissions of the shifts, given by a formation without any former
 * role, open what the former roles opened.
 *
 * @internal
 */
class ShiftPermissionsTest extends FunctionalTestCase
{
    use ShiftScenarios;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testThePlanningOfTheShifts(): void
    {
        $shift = static::aBookableShift();
        $modal = '/booking/admin/bucket/' . $shift->getId() . '/show';

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'shift.admin.view']));
        $crawler = $client->request('GET', '/admin/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/booking/admin"]'));
        $this->assertCount(0, $crawler->filterXPath('//a[@href="/shift/new"]'));
        $client->request('GET', '/booking/admin');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the planning');
        $crawler = $client->request('GET', $modal);
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'a shift');
        $this->assertCount(0, $crawler->filterXPath('//form[contains(@action, "/book_admin")]'), 'without booking');
        $this->assertCount(0, $crawler->filterXPath('//form[contains(@action, "/lock")]'), 'without locking');
        $client->request('GET', '/shift/new');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $member = static::aMembership()->getMainBeneficiary();
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'shift.book.edit']));
        $crawler = $client->request('GET', $modal);
        $this->assertCount(1, $crawler->filterXPath('//form[contains(@action, "/book_admin")]'));
        $this->bookAdmin($client, $shift->getId(), $member);
        $this->assertTrue($client->getResponse()->isRedirect('/booking/admin'));
        $this->assertSame($member->getId(), static::reloaded($shift)->getShifter()->getId(), 'booked');
    }

    public function testTheWeekType(): void
    {
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'period.edit']));
        $crawler = $client->request('GET', '/admin/period/');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(0, $crawler->filterXPath('//a[@href="/admin/period/copy"]'), 'without copying');
        $client->request('GET', '/admin/period/copy');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'period.edit', 'period.generate']));
        $crawler = $client->request('GET', '/admin/period/');
        $this->assertCount(1, $crawler->filterXPath('//a[@href="/admin/period/copy"]'));
        $client->request('GET', '/admin/period/copy');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testTheJobsTheExemptionReasonsAndTheCancellations(): void
    {
        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'job.edit']));
        $client->request('GET', '/admin/job/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the jobs');
        $client->request('GET', '/admin/shifts/exemptions/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('GET', '/admin/shifts/freelogs/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client = static::createAuthenticatedClient($this->memberWith(['admin.access', 'exemption_reason.edit', 'shift.freelog.view']));
        $client->request('GET', '/admin/shifts/exemptions/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the exemption reasons');
        $client->request('GET', '/admin/shifts/freelogs/');
        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'the cancellations');
        $client->request('GET', '/admin/job/');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    private function bookAdmin($client, int $shiftId, Beneficiary $beneficiary): void
    {
        $name = 'shift_book_forms_' . $shiftId;
        $beneficiary = static::reloaded($beneficiary);
        $client->request('POST', '/shift/' . $shiftId . '/book_admin', [$name => [
            'shifter' => sprintf('#%d %s %s', $beneficiary->getMemberNumber(), $beneficiary->getFirstname(), $beneficiary->getLastname()),
            'fixe' => 0,
            '_token' => static::csrfToken($client, $name),
        ]]);
    }

    /**
     * @param string[] $permissions
     */
    private function memberWith(array $permissions): User
    {
        $formation = new Formation();
        $formation->setName('formation-' . uniqid());
        $formation->setRoles($permissions);
        static::persist($formation);
        $user = UserBuilder::aUser()->build();
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->withUser($user)->build();
        $beneficiary->addFormation($formation);
        static::persist(MembershipBuilder::aMembership()->withMainBeneficiary($beneficiary)->build());

        return $user;
    }
}
