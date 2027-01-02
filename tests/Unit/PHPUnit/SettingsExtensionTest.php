<?php

namespace App\Tests\Unit\PHPUnit;

use App\Tests\PHPUnit\SettingsExtension;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @setting SETTINGS_EXTENSION_A=from the class
 * @setting SETTINGS_EXTENSION_B=from the class
 */
class SettingsExtensionTest extends TestCase
{
    /**
     * @setting SETTINGS_EXTENSION_B=from the method
     */
    public function testTheTestRunsWithTheSettingsItDeclares(): void
    {
        $this->assertSame('from the class', $_ENV['SETTINGS_EXTENSION_A']);
        $this->assertSame('from the method', $_ENV['SETTINGS_EXTENSION_B']);
        $this->assertSame('from the method', $_SERVER['SETTINGS_EXTENSION_B']);
    }

    public function testTheOriginalValuesAreRestoredAfterTheTest(): void
    {
        $_ENV['SETTINGS_EXTENSION_A'] = 'original';
        unset($_SERVER['SETTINGS_EXTENSION_A']);

        $extension = new SettingsExtension();
        $extension->executeBeforeTest(self::class . '::testTheTestRunsWithTheSettingsItDeclares with data set #0');
        $this->assertSame('from the class', $_ENV['SETTINGS_EXTENSION_A']);

        $extension->executeAfterTest(self::class . '::testTheTestRunsWithTheSettingsItDeclares', 0.0);
        $this->assertSame('original', $_ENV['SETTINGS_EXTENSION_A']);
        $this->assertArrayNotHasKey('SETTINGS_EXTENSION_A', $_SERVER);
    }
}
