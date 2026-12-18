<?php

namespace App\Tests\Unit\Command;

use App\Command\CsvCommand;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class CsvCommandTest extends TestCase
{
    public function testConvertsTheCellsOfALatin1LineToUtf8(): void
    {
        $command = new class ('test:csv') extends CsvCommand {
            public function convert(array $data): array
            {
                return self::latin1ToUtf8($data);
            }
        };

        // "Hélène", "Françoise" and "Noël" as a spreadsheet saves them in ISO-8859-1
        $line = ["H\xE9l\xE8ne", "Fran\xE7oise", "No\xEBl", 'Dupont', '', null];

        $this->assertSame(['Hélène', 'Françoise', 'Noël', 'Dupont', '', ''], $command->convert($line));
    }
}
