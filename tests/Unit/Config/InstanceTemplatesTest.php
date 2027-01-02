<?php

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * The settings of the instances (.env.<instance>.dist), applied on top of
 * .env.dist.
 *
 * @internal
 */
class InstanceTemplatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /**
     * @dataProvider provideTemplates
     */
    public function testEverySettingExistsInTheReferenceTemplate(string $template): void
    {
        $unknown = array_diff_key(self::settings($template), self::settings('.env.dist'));

        $this->assertSame([], array_keys($unknown), 'Misspelled, or renamed in .env.dist.');
    }

    /**
     * These files are public, and only hold how the instance works.
     *
     * @dataProvider provideTemplates
     */
    public function testNoCredentialIsPublished(string $template): void
    {
        $credentials = preg_grep('/SECRET|PASSWORD|TOKEN|CLIENT_ID|_DSN$|^DATABASE_|^APP_/', array_keys(self::settings($template)));

        $this->assertSame([], array_values($credentials));
    }

    public function provideTemplates(): iterable
    {
        foreach (glob(self::ROOT . '/.env.*.dist') as $path) {
            yield basename($path) => [basename($path)];
        }
    }

    /**
     * Guards the "instance-tests" job of the CI, which would be green without
     * testing anything of the instance if its settings were not loaded.
     */
    public function testTheSuiteRunsWithTheSettingsOfTheInstance(): void
    {
        $instance = getenv('INSTANCE');
        if (!$instance) {
            $this->markTestSkipped('INSTANCE is not set: the suite runs with the settings of .env.test.');
        }

        $expected = self::settings(sprintf('.env.%s.dist', $instance));

        $this->assertNotEmpty($expected);
        $this->assertEquals($expected, array_intersect_key($_ENV, $expected));
    }

    /**
     * @return array<string, string>
     */
    private static function settings(string $template): array
    {
        return (new Dotenv(false))->parse(file_get_contents(self::ROOT . '/' . $template), $template);
    }
}
