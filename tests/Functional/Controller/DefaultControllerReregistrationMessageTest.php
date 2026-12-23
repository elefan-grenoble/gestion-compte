<?php

namespace App\Tests\Functional\Controller;

use App\Entity\DynamicContent;
use App\Entity\Membership;
use App\Service\MembershipService;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\MembershipBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The re-registration message on the home page of a member whose membership
 * expires soon comes from the dynamic content REREGISTRATION_MESSAGE.
 *
 * @internal
 */
class DefaultControllerReregistrationMessageTest extends FunctionalTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheContentIsShownWithItsVariables(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('Plus que **{{ remainingDays }} jours**.');

        $this->assertSame('Plus que <strong>' . $this->remainingDays($member) . ' jours</strong>.', $this->banner($client, $member));
    }

    public function testAnEmptyContentShowsNoBanner(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('');

        $this->assertNull($this->banner($client, $member));
    }

    public function testAnInvalidContentFallsBackToTheDefaultMessage(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('Plus que {{ remainingDays jours');

        $this->assertStringContainsString('Ton adhésion expire dans ' . $this->remainingDays($member) . ' jours.', $this->banner($client, $member));
    }

    public function testAnExpiredMemberIsToldSinceWhen(): void
    {
        $client = static::createClient();
        // more than a month, so that the days are not those left over a number of months
        $member = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-1 year -40 days'))->build());

        // The membership ran until the end of that day: the day itself is not counted.
        $lastDay = static::$container->get(MembershipService::class)->getExpire($member);
        $days = $this->daysBetween($lastDay, new \DateTime()) - 1;

        $this->assertStringContainsString('ton adhésion a expiré il y a ' . $days . ' jours...', $this->homePageOf($client, $member));
    }

    /**
     * @dataProvider pendingFreezesProvider
     */
    public function testAMemberWaitingForAFreezeIsToldWhenItComes(bool $frozen, string $message): void
    {
        $client = static::createClient();
        $member = MembershipBuilder::aMembership()->frozen($frozen)->build();
        $member->setFrozenChange(true);
        static::persist($member);

        $lastDay = static::$container->get(MembershipService::class)->getEndOfCycle($member);

        $this->assertStringContainsString(
            sprintf($message, $this->daysBetween(new \DateTime(), $lastDay)),
            $this->homePageOf($client, $member)
        );
    }

    public function pendingFreezesProvider(): array
    {
        return [
            'active, to be frozen' => [false, 'ton compte sera gelé dans %d jours, le '],
            'frozen, to be unfrozen' => [true, 'ton compte sera dégelé dans %d jours, le '],
        ];
    }

    private function daysBetween(\DateTime $from, \DateTime $to): int
    {
        // At noon, so that a change of time in between does not count.
        return (int) round(((clone $to)->modify('12:00')->getTimestamp() - (clone $from)->modify('12:00')->getTimestamp()) / 86400);
    }

    private function homePageOf(KernelBrowser $client, Membership $member): string
    {
        static::logIn($client, $member->getMainBeneficiary()->getUser());
        $client->request('GET', '/');

        return html_entity_decode($client->getResponse()->getContent(), ENT_QUOTES);
    }

    private function aMembershipExpiringSoon(): Membership
    {
        // one year of membership, registered nearly a year ago: about ten days left
        return static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-1 year +10 days'))->build());
    }

    private function remainingDays(Membership $member): int
    {
        return intval(static::$container->get(MembershipService::class)->getRemainder($member)->format('%R%a'));
    }

    private function setContent(string $content): void
    {
        $em = static::entityManager();
        foreach ($em->getRepository(DynamicContent::class)->findBy(['code' => 'REREGISTRATION_MESSAGE']) as $dynamicContent) {
            $dynamicContent->setContent($content);
        }
        $em->flush();
    }

    /**
     * HTML inside the paragraph of the re-registration banner, null without banner.
     */
    private function banner(KernelBrowser $client, Membership $member): ?string
    {
        static::logIn($client, $member->getMainBeneficiary()->getUser());
        $crawler = $client->request('GET', '/');
        $this->assertSame(200, $client->getResponse()->getStatusCode());

        // the card-panel of the banner is the only one with white-text (the flash messages put it on a span)
        $banner = $crawler->filterXPath("//div[contains(@class, 'card-panel') and contains(@class, 'white-text')]/p");

        return $banner->count() > 0 ? trim($banner->first()->html()) : null;
    }
}
