<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Membership;
use App\Entity\MembershipShiftExemption;
use App\Entity\ShiftExemption;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\CycleScenarios;
use App\Tests\Support\ShiftScenarios;

/**
 * The shift exemptions of a membership (/admin/membershipshiftexemption):
 * creation over a period, refusal when a shift is already booked in it,
 * deletion rights, and the filter form.
 *
 * @internal
 */
class AdminMembershipShiftExemptionTest extends FunctionalTestCase
{
    use CycleScenarios;
    use ShiftScenarios;

    // --- creation ------------------------------------------------------------

    public function testAnExemptionIsCreatedOverAFuturePeriod(): void
    {
        $client = static::createClient();
        $manager = $this->aUserWithRoles('ROLE_USER_MANAGER');
        $member = static::aMembership();
        $reason = $this->aReason('Maternity');
        static::logIn($client, $manager);
        [$start, $end] = static::aCycle($client);

        $this->postNew($client, $member, $reason, $start, $end);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/membershipshiftexemption/'), 'Answered ' . $client->getResponse()->getStatusCode());
        $this->assertSame(["L'exemption de créneau a bien été crée !"], static::flashes($client)['success'] ?? []);
        $exemptions = static::entityManager()->getRepository(MembershipShiftExemption::class)->findAll();
        $this->assertCount(1, $exemptions);
        $this->assertSame($member->getId(), $exemptions[0]->getMembership()->getId());
        $this->assertSame($reason->getId(), $exemptions[0]->getShiftExemption()->getId());
        $this->assertEquals(new \DateTime($start), $exemptions[0]->getStart());
        $this->assertEquals(new \DateTime($end), $exemptions[0]->getEnd());
        $this->assertSame($manager->getId(), $exemptions[0]->getCreatedBy()->getId());
    }

    public function testAnExemptionIsRefusedWhenAShiftIsBookedInThePeriod(): void
    {
        $client = static::createClient();
        $member = static::aMembership();
        [$start, $end] = static::aCycle($client);
        $this->aShiftBookedBy($member, $start . ' +5 days 09:00');
        $reason = $this->aReason('Travel');
        static::logIn($client, $this->aUserWithRoles('ROLE_USER_MANAGER'));

        $this->postNew($client, $member, $reason, $start, $end);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('le membre a déjà des créneaux planifiés', $client->getResponse()->getContent());
        $this->assertSame([], static::entityManager()->getRepository(MembershipShiftExemption::class)->findAll());
    }

    public function testAShiftOutsideThePeriodDoesNotPreventTheExemption(): void
    {
        $client = static::createClient();
        $member = static::aMembership();
        [$start, $end] = static::aCycle($client);
        $this->aShiftBookedBy($member, $end . ' +5 days 09:00');
        $reason = $this->aReason('Travel');
        static::logIn($client, $this->aUserWithRoles('ROLE_USER_MANAGER'));

        $this->postNew($client, $member, $reason, $start, $end);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/membershipshiftexemption/'));
        $this->assertCount(1, static::entityManager()->getRepository(MembershipShiftExemption::class)->findAll());
    }

    /**
     * @dataProvider invalidPeriods
     */
    public function testAnInvalidPeriodCreatesNothing(string $start, string $end): void
    {
        $client = static::createClient();
        $member = static::aMembership();
        $reason = $this->aReason('Travel');
        static::logIn($client, $this->aUserWithRoles('ROLE_USER_MANAGER'));

        $this->postNew($client, $member, $reason, $start, $end);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), 'The form is shown again.');
        $this->assertSame([], static::entityManager()->getRepository(MembershipShiftExemption::class)->findAll());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function invalidPeriods(): array
    {
        return [
            'starts today' => ['today', '+20 days'],
            'starts in the past' => ['-3 days', '+20 days'],
            'ends before it starts' => ['+10 days', '+5 days'],
            'ends the day it starts' => ['+10 days', '+10 days'],
        ];
    }

    // --- deletion -------------------------------------------------------------

    public function testAUserManagerDeletesAnExemptionWhichHasNotStarted(): void
    {
        $client = static::createClient();
        $exemption = $this->anExemption(static::aMembership(), '+5 days', '+30 days');
        $id = $exemption->getId();
        static::logIn($client, $this->aUserWithRoles('ROLE_USER_MANAGER'));

        $this->postDelete($client, $exemption);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/membershipshiftexemption/'));
        $this->assertSame(["L'exemption de créneau a bien été supprimée !"], static::flashes($client)['success'] ?? []);
        $this->assertNull(static::entityManager()->find(MembershipShiftExemption::class, $id));
    }

    public function testAUserManagerCannotDeleteAnExemptionWhichHasStarted(): void
    {
        $client = static::createClient();
        $exemption = $this->anExemption(static::aMembership(), '-3 days', '+30 days');
        $id = $exemption->getId();
        static::logIn($client, $this->aUserWithRoles('ROLE_USER_MANAGER'));

        $this->postDelete($client, $exemption);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/membershipshiftexemption/' . $id . '/edit'));
        $this->assertSame(["Vous n'avez pas les droits pour supprimer une exemption déjà commencée"], static::flashes($client)['warning'] ?? []);
        $this->assertNotNull(static::entityManager()->find(MembershipShiftExemption::class, $id));
    }

    public function testASuperAdminDeletesAnExemptionWhichHasStarted(): void
    {
        $client = static::createClient();
        $exemption = $this->anExemption(static::aMembership(), '-3 days', '+30 days');
        $id = $exemption->getId();
        static::logIn($client, $this->aUserWithRoles('ROLE_SUPER_ADMIN'));

        $this->postDelete($client, $exemption);

        $this->assertSame(["L'exemption de créneau a bien été supprimée !"], static::flashes($client)['success'] ?? []);
        $this->assertNull(static::entityManager()->find(MembershipShiftExemption::class, $id));
    }

    // --- listing and filter ----------------------------------------------------

    public function testTheFilterFormWithEmptyValuesListsEveryExemption(): void
    {
        $client = static::createClient();
        $first = $this->anExemption(static::aMembership(), '+5 days', '+30 days');
        $second = $this->anExemption(static::aMembership(), '-30 days', '-5 days');
        static::logIn($client, $this->aUserWithRoles('ROLE_USER_MANAGER'));

        $this->postFilter($client, ['membership' => '', 'shiftExemption' => '']);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertEqualsCanonicalizing([$first->getId(), $second->getId()], $this->listedExemptions($client));
    }

    public function testTheListCanBeFilteredByMemberAndByReason(): void
    {
        $client = static::createClient();
        $member = static::aMembership();
        $wanted = $this->anExemption($member, '+5 days', '+30 days', 'Maternity');
        $this->anExemption(static::aMembership(), '+5 days', '+30 days', 'Maternity');
        $otherReason = $this->anExemption($member, '+50 days', '+60 days', 'Travel');
        static::logIn($client, $this->aUserWithRoles('ROLE_USER_MANAGER'));

        $this->postFilter($client, ['membership' => $member->getMemberNumberWithBeneficiaryListString(), 'shiftExemption' => '']);
        $byMember = $this->listedExemptions($client);
        $this->postFilter($client, ['membership' => $member->getMemberNumberWithBeneficiaryListString(), 'shiftExemption' => (string) $wanted->getShiftExemption()->getId()]);
        $byMemberAndReason = $this->listedExemptions($client);

        $this->assertEqualsCanonicalizing([$wanted->getId(), $otherReason->getId()], $byMember);
        $this->assertSame([$wanted->getId()], $byMemberAndReason);
    }

    // --- helpers ---------------------------------------------------------------

    private function aShiftBookedBy(Membership $member, string $start): void
    {
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime($start))->bookedBy($member->getMainBeneficiary())->build();
        static::persist($shift->getJob(), $shift);
    }

    private function aReason(string $name): ShiftExemption
    {
        $reason = new ShiftExemption();
        $reason->setName($name);

        return static::persist($reason);
    }

    private function anExemption(Membership $member, string $start, string $end, string $reasonName = 'Reason'): MembershipShiftExemption
    {
        $reason = static::entityManager()->getRepository(ShiftExemption::class)->findOneBy(['name' => $reasonName]) ?? $this->aReason($reasonName);
        $exemption = new MembershipShiftExemption();
        $exemption->setShiftExemption($reason);
        $exemption->setDescription('Test');
        $exemption->setMembership($member);
        $exemption->setStart(new \DateTime($start));
        $exemption->setEnd(new \DateTime($end));

        return static::persist($exemption);
    }

    private function aUserWithRoles(string ...$roles): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles(...$roles)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    private function postNew($client, Membership $member, ShiftExemption $reason, string $start, string $end): void
    {
        $client->request('POST', '/admin/membershipshiftexemption/new', ['app_membershipshiftexemption' => [
            'shiftExemption' => $reason->getId(),
            'description' => 'Test',
            'membership' => $member->getMemberNumberWithBeneficiaryListString(),
            'start' => (new \DateTime($start))->format('Y-m-d'),
            'end' => (new \DateTime($end))->format('Y-m-d'),
            '_token' => static::csrfToken($client, 'app_membershipshiftexemption'),
        ]]);
    }

    private function postDelete($client, MembershipShiftExemption $exemption): void
    {
        $client->request('DELETE', '/admin/membershipshiftexemption/' . $exemption->getId(), ['form' => ['_token' => static::csrfToken($client, 'form')]]);
    }

    /**
     * @param array<string, string> $fields
     * @param mixed                 $client
     */
    private function postFilter($client, array $fields): void
    {
        $client->request('POST', '/admin/membershipshiftexemption/', ['form' => $fields + ['page' => '1', '_token' => static::csrfToken($client, 'form')]]);
    }

    /**
     * @param mixed $client
     *
     * @return int[]
     */
    private function listedExemptions($client): array
    {
        preg_match_all('#/admin/membershipshiftexemption/(\d+)/edit#', $client->getResponse()->getContent(), $matches);

        return array_map('intval', array_unique($matches[1]));
    }
}
