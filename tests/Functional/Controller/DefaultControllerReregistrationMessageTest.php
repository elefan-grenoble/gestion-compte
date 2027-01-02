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

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testTheContentIsShownWithItsVariables(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('Plus que **{{ remainingDays }} jours**.');

        $this->assertSame('Plus que <strong>' . $this->remainingDays($member) . ' jours</strong>.', $this->banner($client, $member));
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAnEmptyContentShowsNoBanner(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('');

        $this->assertNull($this->banner($client, $member));
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAnInvalidContentFallsBackToTheDefaultMessage(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('Plus que {{ remainingDays jours');

        $this->assertStringContainsString('Ton adhésion expire dans ' . $this->remainingDays($member) . ' jours.', $this->banner($client, $member));
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAnExpiredMemberIsToldSinceWhen(): void
    {
        $client = static::createClient();
        // more than a month, so that the days are not those left over a number of months
        $member = static::persist(MembershipBuilder::aMembership()->registeredOn(new \DateTime('-1 year -40 days'))->build());

        $lastDay = static::$container->get(MembershipService::class)->getExpire($member);
        $before = $this->wholeDaysUntil($lastDay);
        $page = $this->homePageOf($client, $member);

        $this->assertMessageWithDays('ton adhésion a expiré il y a %d jours...', [$before, $this->wholeDaysUntil($lastDay)], $page);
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

        $before = $this->wholeDaysUntil($lastDay);
        $page = $this->homePageOf($client, $member);

        $this->assertMessageWithDays($message, [$before, $this->wholeDaysUntil($lastDay)], $page);
    }

    public function pendingFreezesProvider(): array
    {
        return [
            'active, to be frozen' => [false, 'ton compte sera gelé dans %d jours, le '],
            'frozen, to be unfrozen' => [true, 'ton compte sera dégelé dans %d jours, le '],
        ];
    }

    /**
     * Whole days between now and that instant, past or future, as the page counts them.
     */
    private function wholeDaysUntil(\DateTime $instant): int
    {
        return (int) (new \DateTime())->diff($instant)->days;
    }

    /**
     * The count may change while the page is built: either of the values read
     * before and after the request is right.
     *
     * @param int[] $days
     */
    private function assertMessageWithDays(string $message, array $days, string $page): void
    {
        $pattern = str_replace('%d', '(' . implode('|', array_unique($days)) . ')', preg_quote($message, '#'));

        $this->assertMatchesRegularExpression('#' . $pattern . '#u', $page);
    }

    private function homePageOf(KernelBrowser $client, Membership $member): string
    {
        static::logIn($client, $member->getMainBeneficiary()->getUser());
        $client->request('GET', '/');

        return html_entity_decode($client->getResponse()->getContent(), ENT_QUOTES);
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testAContentThatCannotBeUsedFallsBackToTheDefaultMessage(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('Plus que {{ remainingDays|json_encode }} jours');

        $this->assertStringContainsString('Ton adhésion expire dans ' . $this->remainingDays($member) . ' jours.', $this->banner($client, $member));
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
