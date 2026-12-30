<?php

namespace App\Tests\Unit\Env;

use App\Env\SecretFiles;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class SecretFilesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/secret-files-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (array_diff(scandir($this->dir) ?: [], ['.', '..']) as $entry) {
            $path = $this->dir . '/' . $entry;
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir($this->dir);
    }

    public function testReadsTheFileGivenByNameFile(): void
    {
        $file = $this->secret('database_url', 'mysql://app:s3cret@database:3306/app');

        $this->assertSame(
            ['DATABASE_URL' => 'mysql://app:s3cret@database:3306/app'],
            SecretFiles::read(['DATABASE_URL_FILE' => $file])
        );
    }

    public function testIgnoresTheNewlineAtTheEndOfTheFile(): void
    {
        $unix = $this->secret('unix', "s3cret\n");
        $windows = $this->secret('windows', "s3cret\r\n");

        $this->assertSame(
            ['APP_SECRET' => 's3cret', 'MAILER_DSN' => 's3cret'],
            SecretFiles::read(['APP_SECRET_FILE' => $unix, 'MAILER_DSN_FILE' => $windows])
        );
    }

    public function testKeepsTheSpacesAndInnerNewlinesOfTheSecret(): void
    {
        $file = $this->secret('secret', " s3 cret \nline 2\n");

        $this->assertSame(['APP_SECRET' => " s3 cret \nline 2"], SecretFiles::read(['APP_SECRET_FILE' => $file]));
    }

    public function testReturnsNothingWithoutAnyNameFile(): void
    {
        $this->assertSame([], SecretFiles::read(['APP_SECRET' => 'from-the-environment', 'PATH' => '/usr/bin']));
    }

    public function testAnEmptyNameFileIsIgnored(): void
    {
        $this->assertSame([], SecretFiles::read(['APP_SECRET_FILE' => '']));
    }

    public function testAnEmptyNameDoesNotConflictWithNameFile(): void
    {
        $file = $this->secret('secret', 's3cret');

        $this->assertSame(['APP_SECRET' => 's3cret'], SecretFiles::read(['APP_SECRET' => '', 'APP_SECRET_FILE' => $file]));
    }

    public function testOnlyTheListedVariablesAreRead(): void
    {
        $file = $this->secret('ca', 'certificates');

        $this->assertSame([], SecretFiles::read(['SSL_CERT_FILE' => $file]));
        $this->assertSame([], SecretFiles::read(['APP_SECRET_FILE' => $file], ['DATABASE_URL']));
    }

    public function testEveryVariableOfTheListIsInTheEnvDistTemplate(): void
    {
        $template = $this->envDistTemplate();

        foreach (SecretFiles::NAMES as $name) {
            $this->assertMatchesRegularExpression('/^' . $name . '=/m', $template, $name . ' is not in .env.dist');
        }
    }

    /**
     * A secret added to .env.dist must be added to the list too.
     */
    public function testEverySecretOfTheEnvDistTemplateCanBeGivenAsAFile(): void
    {
        preg_match_all('/^([A-Z0-9_]+(?:SECRET|PASSWORD|DSN|TOKEN))=/m', $this->envDistTemplate(), $matches);

        $this->assertNotEmpty($matches[1]);
        $this->assertSame([], array_values(array_diff($matches[1], SecretFiles::NAMES)));
    }

    public function testRefusesAVariableGivenBothWays(): void
    {
        $file = $this->secret('secret', 's3cret');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('APP_SECRET and APP_SECRET_FILE ("' . $file . '") are both set');

        SecretFiles::read(['APP_SECRET' => 'from-the-environment', 'APP_SECRET_FILE' => $file]);
    }

    public function testRefusesAMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DATABASE_URL_FILE: "' . $this->dir . '/missing" is missing');

        SecretFiles::read(['DATABASE_URL_FILE' => $this->dir . '/missing']);
    }

    /**
     * Docker creates a directory when the source of a bind mount does not exist.
     */
    public function testRefusesADirectory(): void
    {
        mkdir($this->dir . '/database_url');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DATABASE_URL_FILE: "' . $this->dir . '/database_url" is missing, not a file');

        SecretFiles::read(['DATABASE_URL_FILE' => $this->dir . '/database_url']);
    }

    /**
     * @dataProvider emptyContentProvider
     */
    public function testRefusesAnEmptyFile(string $content): void
    {
        $file = $this->secret('secret', $content);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('APP_SECRET_FILE: "' . $file . '" is empty.');

        SecretFiles::read(['APP_SECRET_FILE' => $file]);
    }

    /**
     * @return array<string, array{string}>
     */
    public function emptyContentProvider(): array
    {
        return [
            'nothing' => [''],
            'only a newline' => ["\n"],
        ];
    }

    public function testRefusesAFileThatCannotBeRead(): void
    {
        $file = $this->secret('secret', 's3cret');
        chmod($file, 0);
        if (is_readable($file)) {
            $this->markTestSkipped('The file permissions do not apply to this user (root).');
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('APP_SECRET_FILE: "' . $file . '" is missing, not a file or not readable.');

        SecretFiles::read(['APP_SECRET_FILE' => $file]);
    }

    private function envDistTemplate(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/.env.dist');
    }

    private function secret(string $name, string $content): string
    {
        $file = $this->dir . '/' . $name;
        file_put_contents($file, $content);

        return $file;
    }
}
