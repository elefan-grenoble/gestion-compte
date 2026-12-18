<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Membership;
use App\Entity\MembershipShiftExemption;
use App\Entity\ShiftExemption;
use App\Entity\User;
use App\Service\WeekCycleService;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A shift exemption covers whole cycles. The calendar of the form only lets
 * pick the first and the last day of a cycle; the server checks it too, for
 * a form sent without the calendar.
 *
 * @internal
 */
class AdminMembershipShiftExemptionControllerTest extends FunctionalTestCase
{
    private const PATH = '/admin/membershipshiftexemption/new';

    public function testAnExemptionOverWholeCyclesIsCreated(): void
    {
        $client = static::createAuthenticatedClient($this->aUserManager());
        $membership = $this->aMembership();
        [$start, $end] = $this->aCycle($client);

        $this->submit($client, $membership, $start, $end);

        $this->assertTrue($client->getResponse()->isRedirect(), $client->getResponse()->getContent());
        $exemptions = $this->exemptionsOf($membership);
        $this->assertCount(1, $exemptions);
        $this->assertSame($start, $exemptions[0]->getStart()->format('Y-m-d'));
        $this->assertSame($end, $exemptions[0]->getEnd()->format('Y-m-d'));
    }

    public function testAStartThatIsNotTheFirstDayOfACycleIsRefused(): void
    {
        $client = static::createAuthenticatedClient($this->aUserManager());
        $membership = $this->aMembership();
        [$start, $end] = $this->aCycle($client);
        $tuesday = (new \DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d');

        $crawler = $this->submit($client, $membership, $tuesday, $end);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('le lundi d\'une semaine A', $crawler->text());
        $this->assertCount(0, $this->exemptionsOf($membership));
    }

    public function testAnEndThatIsNotTheLastDayOfACycleIsRefused(): void
    {
        $client = static::createAuthenticatedClient($this->aUserManager());
        $membership = $this->aMembership();
        [$start, $end] = $this->aCycle($client);
        $saturday = (new \DateTimeImmutable($end))->modify('-1 day')->format('Y-m-d');

        $crawler = $this->submit($client, $membership, $start, $saturday);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('le dimanche d\'une semaine D', $crawler->text());
        $this->assertCount(0, $this->exemptionsOf($membership));
    }

    private function submit(KernelBrowser $client, Membership $membership, string $start, string $end): Crawler
    {
        $crawler = $client->request('GET', self::PATH);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        // the calendar of the start is told which days can be picked, the one given here among them
        $allowedDays = $crawler->filterXPath('//input[@id="app_membershipshiftexemption_start"]')->attr('data-allowed-days');
        $this->assertContains($this->aCycle($client)[0], json_decode($allowedDays));

        $form = $crawler->filterXPath('//form[@name="app_membershipshiftexemption"]')->form();
        $options = $crawler->filterXPath('//select[@name="app_membershipshiftexemption[shiftExemption]"]/option')->extract(['value']);

        return $client->submit($form, [
            'app_membershipshiftexemption[membership]' => '#' . $membership->getMemberNumber() . ' Membre',
            'app_membershipshiftexemption[shiftExemption]' => end($options),
            'app_membershipshiftexemption[description]' => 'Congé',
            'app_membershipshiftexemption[start]' => $start,
            'app_membershipshiftexemption[end]' => $end,
        ]);
    }

    /**
     * The first and the last day of a coming cycle, as the application counts
     * the weeks (the test does not depend on the day it runs).
     *
     * @return array{string, string} Y-m-d
     */
    private function aCycle(KernelBrowser $client): array
    {
        /** @var WeekCycleService $weekCycle */
        $weekCycle = $client->getContainer()->get('week_cycle_service');
        $from = new \DateTimeImmutable('+8 days');

        $start = $weekCycle->getDaysOfCycleWeek(0, 1, $from, 12)[1];
        foreach ($weekCycle->getDaysOfCycleWeek(3, 7, $from, 16) as $end) {
            if ($end > $start) {
                return [$start, $end];
            }
        }

        throw new \LogicException('No end of cycle after ' . $start);
    }

    private function aUserManager(): User
    {
        /** @var User $user */
        $user = static::persist(UserBuilder::aUser()->withRoles('ROLE_USER_MANAGER')->build());

        return $user;
    }

    private function aMembership(): Membership
    {
        $exemption = new ShiftExemption();
        $exemption->setName('Congé parental');

        /** @var Membership $membership */
        $membership = static::persist(MembershipBuilder::aMembership()->build(), $exemption);

        return $membership;
    }

    /**
     * @return MembershipShiftExemption[]
     */
    private function exemptionsOf(Membership $membership): array
    {
        $em = static::entityManager();
        $em->clear();

        return $em->getRepository(MembershipShiftExemption::class)->findBy(['membership' => $membership->getId()]);
    }
}
