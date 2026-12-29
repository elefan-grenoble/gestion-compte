<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Event;
use App\Entity\Membership;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * A number left empty in the .env counts as 0, as it did on PHP 7: PHP 8
 * refuses to calculate with an empty string, and the page is an error 500.
 *
 * The settings read by the services and the listeners are covered by their own
 * tests (ShiftServiceUnitTest, TimeLogEventListenerTest).
 *
 * @internal
 */
class EmptyNumericSettingsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    private const EMPTY_SETTINGS = [
        'MAX_NB_OF_PAST_CYCLES_TO_DISPLAY' => '',
        'TIME_AFTER_WHICH_MEMBERS_ARE_LATE_WITH_SHIFTS' => '',
    ];

    public function testTheHomePageShowsTheShiftsOfTheMember(): void
    {
        $member = static::aMembership();

        $client = $this->withEmptySettings(function () use ($member): KernelBrowser {
            $client = $this->clientOf($member);
            $client->request('GET', '/');

            return $client;
        });

        static::assertResponseHas($client, 'créneaux passés');
    }

    public function testTheFileOfAMemberIsShown(): void
    {
        $member = static::aMembership();

        $client = $this->withEmptySettings(static function () use ($member): KernelBrowser {
            $client = static::aClientWithRoles('ROLE_ADMIN');
            $client->request('GET', sprintf('/member/%d/show', $member->getMemberNumber()));

            return $client;
        });

        static::assertResponseHas($client, $member->getMainBeneficiary()->getFirstname());
    }

    public function testTheVoteOfAnEventIsOfferedToTheMember(): void
    {
        $member = static::aMembership();
        $event = $this->aVote();

        $client = $this->withEmptySettings(function () use ($member, $event): KernelBrowser {
            $client = $this->clientOf($member);
            $client->request('GET', '/events/' . $event->getId());

            return $client;
        });

        static::assertResponseHas($client, sprintf('/events/%d/proxy/give', $event->getId()));
    }

    /**
     * With 0 hour, a member needs time in advance to receive a proxy.
     */
    public function testTheSearchOfAProxyLeavesOutTheMembersWithoutTimeInAdvance(): void
    {
        $member = static::aMembership();
        $event = $this->aVote();
        static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Ursula', 'Proxy'))
                ->registeredOn(new \DateTime('-2 months'))
                ->build()
        );

        $client = $this->withEmptySettings(function () use ($member, $event): KernelBrowser {
            $client = $this->clientOf($member);
            static::postForm($client, sprintf('/events/%d/proxy/find_beneficiary', $event->getId()), 'form', ['firstname' => 'Ursula']);

            return $client;
        });

        static::assertResponseHas($client, 'Certains bénéficiaires ne sont pas présents');
    }

    public function testTheSignatureSheetIsShown(): void
    {
        $member = static::aMembership();
        $event = $this->aVote();

        $client = $this->withEmptySettings(static function () use ($event): KernelBrowser {
            $client = static::aClientWithRoles('ROLE_PROCESS_MANAGER');
            $client->request('GET', sprintf('/admin/events/%d/signatures/', $event->getId()));

            return $client;
        });

        static::assertResponseHas($client, $member->getMainBeneficiary()->getLastname());
    }

    private function withEmptySettings(callable $visit): KernelBrowser
    {
        return static::withEnv(self::EMPTY_SETTINGS, $visit);
    }

    private function clientOf(Membership $membership): KernelBrowser
    {
        $client = static::createClient();
        static::logIn($client, $membership->getMainBeneficiary()->getUser());

        return $client;
    }

    private function aVote(): Event
    {
        $event = new Event();
        $event->setTitle('Vote');
        $event->setDate(new \DateTime('+30 days'));
        $event->setDisplayedHome(false);
        $event->setNeedProxy(true);

        return static::persist($event);
    }
}
