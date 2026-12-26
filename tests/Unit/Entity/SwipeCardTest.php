<?php

namespace App\Tests\Unit\Entity;

use App\Entity\SwipeCard;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class SwipeCardTest extends TestCase
{
    /** The 95 bars of the EAN-13 code of the badge 421234567890, as PHP 7.4.33 drew them (1 for black). */
    private const BARS = '10100100110110011001001101111010011101011100101010101000010001001001000111010011100101001110101';

    /**
     * The barcode printed on a badge must stay the one the card reader knows.
     */
    public function testTheBarcodeOfABadgeIsTheOneDrawnByPhp74(): void
    {
        $card = new SwipeCard();
        $card->setCode('421234567890');

        $image = imagecreatefromstring($card->getBarcode());

        $this->assertSame(2 * strlen(self::BARS), imagesx($image), 'Each bar is two pixels wide.');
        $bars = '';
        for ($x = 1; $x < imagesx($image); $x += 2) {
            $color = imagecolorsforindex($image, imagecolorat($image, $x, 10));
            $bars .= $color['alpha'] < 64 && $color['red'] < 128 ? '1' : '0';
        }
        $this->assertSame(self::BARS, $bars);
    }

    /**
     * What the card reader sends: the 12 digits of the badge and their check digit.
     *
     * @dataProvider scannedCodes
     */
    public function testOnlyACodeWithItsCheckDigitIsABadge(string $scanned, bool $valid): void
    {
        $this->assertSame($valid, (bool) SwipeCard::checkEAN13($scanned));
    }

    public function scannedCodes(): array
    {
        return [
            'right check digit' => ['4006381333931', true],
            'wrong check digit' => ['4006381333932', false],
            'right check digit, zero' => ['4212345678400', true],
            'wrong check digit where zero is expected' => ['4212345678405', false],
            'without its check digit, which is zero' => ['421234567840', false],
            'one digit too many' => ['40063813339321', false],
            'a letter O for a zero' => ['4O06381333931', false],
            'empty' => ['', false],
        ];
    }
}
