<?php

namespace App\Tests\Unit\Command;

use App\Command\AnonymizeVerifyCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:anonymize:verify, the check an export has to pass (exit code 0) before
 * it is shared.
 *
 * @internal
 */
class AnonymizeVerifyCommandTest extends TestCase
{
    /** @var string */
    private $dump;

    protected function setUp(): void
    {
        $this->dump = tempnam(sys_get_temp_dir(), 'dump');
    }

    protected function tearDown(): void
    {
        unlink($this->dump);
    }

    public function testACleanDumpPasses(): void
    {
        $tester = $this->verify("-- Éloïse\nINSERT INTO fos_user VALUES (1,'smorizot_1@example.invalid');\n");

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testADumpWithALineThatIsNotUtf8IsRefused(): void
    {
        $tester = $this->verify("INSERT INTO fos_user VALUES (1,'smorizot_1@example.invalid');\nINSERT INTO note VALUES (1,'caf\xE9');\n");

        $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('line 2: could not be checked', $tester->getDisplay());
    }

    private function verify(string $sql): CommandTester
    {
        file_put_contents($this->dump, $sql);
        $tester = new CommandTester(new AnonymizeVerifyCommand());
        $tester->execute(['dump' => $this->dump]);

        return $tester;
    }
}
