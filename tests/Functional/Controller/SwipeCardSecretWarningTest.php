<?php

namespace App\Tests\Functional\Controller;

use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Security\ChecksRoleAccess;
use App\Tests\Support\ShiftScenarios;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Dotenv\Dotenv;

/**
 * The administration page tells the administrators that SWIPE_CARD_SECRET is
 * still an example value. It is a notice only: the application goes on with
 * the key it has, on which the badges already printed depend.
 *
 * @internal
 */
class SwipeCardSecretWarningTest extends FunctionalTestCase
{
    use ChecksRoleAccess;
    use ShiftScenarios;

    private const WARNING = 'data-cy="swipe_card_secret_warning"';

    /**
     * @dataProvider exampleSecretProvider
     */
    public function testAnAdministratorIsToldAboutAnExampleKey(string $secret): void
    {
        $this->assertStringContainsString(self::WARNING, $this->administrationPage('ROLE_ADMIN', $secret));
    }

    public function exampleSecretProvider(): array
    {
        return [
            'former .env.dist' => ['SwipeSecretToEncryptNumberInUrl'],
            'parameters.yml.dist of 1.47' => ['ThisTokenIsNotSoSecretChangeIt'],
            'current .env.dist' => [self::secretOfEnvDist()],
            'empty' => [''],
        ];
    }

    public function testTheWarningLinksToTheUpgradeGuide(): void
    {
        $page = new Crawler($this->administrationPage('ROLE_ADMIN', ''), 'https://example.org/admin/');

        $this->assertStringStartsWith(
            'https://github.com/elefan-grenoble/gestion-compte/blob/main/doc/maj-v2.0.md#',
            $page->selectLink('la marche à suivre')->link()->getUri()
        );
    }

    public function testNothingIsSaidAboutAKeyOfTheirOwn(): void
    {
        $this->assertStringNotContainsString(self::WARNING, $this->administrationPage('ROLE_ADMIN', 'a-key-of-this-cooperative'));
    }

    public function testTheOtherManagersAreNotTold(): void
    {
        $this->assertStringNotContainsString(self::WARNING, $this->administrationPage('ROLE_USER_MANAGER', 'SwipeSecretToEncryptNumberInUrl'));
    }

    public function testEnvDistHasNoUsableKey(): void
    {
        $this->assertSame('<change-me>', self::secretOfEnvDist());
    }

    private function administrationPage(string $role, string $secret): string
    {
        return static::withEnv(['SWIPE_CARD_SECRET' => $secret], function () use ($role): string {
            static::createClient();
            $client = static::createAuthenticatedClient(static::aMemberWithRole($role));
            $client->request('GET', '/admin/');
            $this->assertSame(200, $client->getResponse()->getStatusCode());

            return $client->getResponse()->getContent();
        });
    }

    private static function secretOfEnvDist(): string
    {
        $path = dirname(__DIR__, 3) . '/.env.dist';

        return (new Dotenv(false))->parse(file_get_contents($path), $path)['SWIPE_CARD_SECRET'];
    }
}
