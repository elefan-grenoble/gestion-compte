<?php

namespace App\Tests\Functional\Controller;

use App\Controller\DefaultController;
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
    /** The text of the "warning" flash messages (CssSelector is not installed). */
    private const WARNING_BANNERS = "//div[contains(concat(' ', normalize-space(@class), ' '), ' card-panel ')"
        . " and contains(concat(' ', normalize-space(@class), ' '), ' warning ')]/span";

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheDefaultContentGivesTheFormerMessage(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent(DefaultController::REREGISTRATION_MESSAGE_DEFAULT);

        $warnings = $this->homeWarnings($client, $member);

        $currency = $client->getContainer()->getParameter('local_currency_name');
        $this->assertContains(
            'Ton adhésion expire dans ' . $this->remainingDays($member) . " jours.\n"
            . 'Tu peux ré-adhérer en ligne par carte bancaire ou bien au bureau des membres par chèque, espèce ou ' . $currency . '.',
            $warnings
        );
    }

    public function testTheMessageFollowsTheEditedContent(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent("Plus que **{{ remainingDays }} jours** avant le {{ expirationDate|date('d/m/Y') }} !");

        $html = $this->homeWarningsHtml($client, $member);

        $expire = static::$container->get(MembershipService::class)->getExpire($member);
        $this->assertContains(
            'Plus que <strong>' . $this->remainingDays($member) . ' jours</strong> avant le ' . $expire->format('d/m/Y') . ' !',
            $html
        );
    }

    public function testAnEmptyContentShowsNoMessage(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('');

        $warnings = $this->homeWarnings($client, $member);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame([], array_values(array_filter($warnings, function (string $warning) {
            return false !== strpos($warning, 'expire dans');
        })));
    }

    public function testAContentThatCannotBeRenderedFallsBackToTheDefaultMessage(): void
    {
        $client = static::createClient();
        $member = $this->aMembershipExpiringSoon();
        $this->setContent('Plus que {{ remainingDays jours');

        $warnings = $this->homeWarnings($client, $member);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertCount(1, array_filter($warnings, function (string $warning) use ($member) {
            return false !== strpos($warning, 'Ton adhésion expire dans ' . $this->remainingDays($member) . ' jours.');
        }));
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
        foreach ($em->getRepository(DynamicContent::class)->findBy(['code' => DefaultController::REREGISTRATION_MESSAGE_CODE]) as $dynamicContent) {
            $dynamicContent->setContent($content);
        }
        $em->flush();
    }

    /**
     * Text of the warning banners on the home page of the member.
     *
     * @return string[]
     */
    private function homeWarnings(KernelBrowser $client, Membership $member): array
    {
        static::logIn($client, $member->getMainBeneficiary()->getUser());
        $crawler = $client->request('GET', '/');

        return $crawler->filterXPath(self::WARNING_BANNERS)->each(function ($node) {
            return trim($node->text(null, false));
        });
    }

    /**
     * HTML of the warning banners on the home page of the member.
     *
     * @return string[]
     */
    private function homeWarningsHtml(KernelBrowser $client, Membership $member): array
    {
        static::logIn($client, $member->getMainBeneficiary()->getUser());
        $crawler = $client->request('GET', '/');

        return $crawler->filterXPath(self::WARNING_BANNERS)->each(function ($node) {
            return trim($node->html());
        });
    }
}
