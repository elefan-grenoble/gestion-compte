<?php

namespace App\Tests\Support;

use App\Entity\User;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Helpers of the tests that post back-office forms the way a browser does:
 * a member holding some roles, the CSRF token of the form, the fields under
 * the form name.
 *
 * Needs PersistsEntities and ShiftScenarios (FunctionalTestCase subclasses
 * using both).
 *
 * @internal
 */
trait AdminFormPosts
{
    /**
     * A member (with a beneficiary, as most controllers need one) holding the
     * given roles.
     */
    protected static function aMemberWithRoles(string ...$roles): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles(...$roles)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    /**
     * A client logged in as a new member holding the given roles.
     */
    protected static function aClientWithRoles(string ...$roles): KernelBrowser
    {
        $client = static::createClient();
        static::logIn($client, static::aMemberWithRoles(...$roles));

        return $client;
    }

    /**
     * Submits the fields of a named form with its CSRF token. The token of a
     * form built without a name is "form".
     *
     * @param array<string, mixed> $fields
     */
    protected static function postForm(KernelBrowser $client, string $url, string $formName, array $fields, string $method = 'POST'): void
    {
        $client->request($method, $url, [$formName => $fields + ['_token' => static::csrfToken($client, $formName)]]);
    }

    /**
     * Asserts the response contains the text (HTML entities decoded) without
     * dumping the whole page when it does not.
     */
    protected static function assertResponseHas(KernelBrowser $client, string $needle): void
    {
        $content = html_entity_decode((string) $client->getResponse()->getContent(), ENT_QUOTES);
        static::assertTrue(
            false !== strpos($content, $needle),
            sprintf('The response (HTTP %d) does not contain "%s". Messages on the page: %s', $client->getResponse()->getStatusCode(), $needle, static::pageMessages($content))
        );
    }

    /**
     * Asserts the response does not contain the text.
     */
    protected static function assertResponseLacks(KernelBrowser $client, string $needle, string $why = ''): void
    {
        $content = html_entity_decode((string) $client->getResponse()->getContent(), ENT_QUOTES);
        static::assertTrue(false === strpos($content, $needle), sprintf('The response (HTTP %d) contains "%s". %s', $client->getResponse()->getStatusCode(), $needle, $why));
    }

    /**
     * The texts of the error and flash blocks of a page, for failure messages.
     */
    protected static function pageMessages(string $html): string
    {
        preg_match_all('/<[a-z]+[^>]*class="[^"]*(?:error|helper-text|flash|alert|card-panel)[^"]*"[^>]*>(.*?)<\//s', $html, $matches);

        return substr(trim(preg_replace('/\s+/', ' ', strip_tags(implode(' | ', $matches[1])))), 0, 300);
    }

    /**
     * The text of the flash messages the last response carries, by type, read
     * from the session (peek: not consumed).
     *
     * @return string[]
     */
    protected static function flashTexts(KernelBrowser $client, string $type): array
    {
        return static::flashes($client)[$type] ?? [];
    }
}
