<?php

namespace App\Tests\Unit\Helper;

use App\Helper\SwipeCard;
use PHPUnit\Framework\TestCase;

/**
 * Badge codes and links already in the hands of the members: they were written
 * once and must be read the same way by every version of PHP.
 *
 * @internal
 */
class SwipeCardTest extends TestCase
{
    private const SECRET = 'SwipeSecretToEncryptNumberInUrl';

    /**
     * The reference values were produced by PHP 7.4.33.
     *
     * @dataProvider codesWrittenByPhp74
     */
    public function testACodeWrittenByPhp74IsReadAndWrittenTheSameWay(string $text, string $code): void
    {
        $helper = new SwipeCard(self::SECRET);

        $this->assertSame($text, $helper->vigenereDecode($code));
        $this->assertSame($code, $helper->vigenereEncode($text));
    }

    public function codesWrittenByPhp74(): array
    {
        return [
            'badge number' => ['421234567890', 'h6maopiHmpmpna2E'],
            'invitation link' => ['marie.dupont@example.org', 'wNjb2cqBydji1OLIr6rmxN/p3Nl85N/J'],
            'invitation link longer than the secret' => [
                'une.adresse.plus.longue.que.la.cle@example.org',
                'yOXOnsa318jl2NmC37Hj1qDl3+K16tKQ1ueunMHTmrbjzrDKy8bQ4tHZgt631Q==',
            ],
            'accented address' => ['prénom.accentué@example.org', 'w+ksGdPC0pHTyNe53bnjJhu51eyv4t3OyqC44Lw='],
            'link of a code change mail' => ['admin,code:12,ts:1766400000', 'tNvW2dN/yNLWyq6FoXHi1qyqp6qEqZ2SlaJ5'],
        ];
    }
}
