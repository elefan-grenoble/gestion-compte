<?php

namespace App\Tests\PHPUnit;

use PHPUnit\Runner\AfterTestHook;
use PHPUnit\Runner\BeforeTestHook;
use PHPUnit\Util\Test;

/**
 * Sets, for the duration of a test, the settings (environment variables) it
 * declares it relies on, with one "@setting NAME=value" per setting in the
 * docblock of its class or of its method (the method wins).
 *
 * The suite also runs with the settings of real instances (.env.<instance>.dist,
 * job "instance-tests" of the CI). A test about a behaviour that only exists
 * with a given setting, such as the weeks of CYCLE_TYPE=abcd, has to say so
 * instead of counting on the value of .env.test.
 *
 * The variables are set before setUp(), hence before the kernel of the test
 * boots, but after setUpBeforeClass().
 */
final class SettingsExtension implements BeforeTestHook, AfterTestHook
{
    /** @var array<string, array{0: null|string, 1: null|string}> values to restore, in the env then the server superglobal */
    private $previous = [];

    public function executeBeforeTest(string $test): void
    {
        foreach (self::settingsOf($test) as $name => $value) {
            $this->previous[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    }

    public function executeAfterTest(string $test, float $time): void
    {
        foreach ($this->previous as $name => [$env, $server]) {
            if (null === $env) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $env;
            }
            if (null === $server) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $server;
            }
        }
        $this->previous = [];
    }

    /**
     * @param string $test "Class::method" or "Class::method with data set ..."
     *
     * @return array<string, string>
     */
    public static function settingsOf(string $test): array
    {
        if (!preg_match('/^([\w\\\]+)::(\w+)/', $test, $matches) || !method_exists($matches[1], $matches[2])) {
            return [];
        }

        $annotations = Test::parseTestMethodAnnotations($matches[1], $matches[2]);
        $settings = [];
        foreach (['class', 'method'] as $level) {
            foreach ($annotations[$level]['setting'] ?? [] as $setting) {
                if (!preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', $setting, $parts)) {
                    throw new \LogicException(sprintf('%s: "@setting %s" is not of the form NAME=value.', $test, $setting));
                }
                $settings[$parts[1]] = $parts[2];
            }
        }

        return $settings;
    }
}
