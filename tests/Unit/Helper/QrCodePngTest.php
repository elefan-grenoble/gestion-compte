<?php

namespace App\Tests\Unit\Helper;

use App\Helper\QrCodePng;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class QrCodePngTest extends TestCase
{
    /**
     * Badges and the `qr` Twig filter share this PNG (C-BUG-7: both called
     * the endroid/qr-code 3 API while version 4 is installed).
     */
    public function testRendersASquarePng(): void
    {
        $png = QrCodePng::fromText('https://example.org/sw/in/abc');

        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $this->assertSame([QrCodePng::SIZE, QrCodePng::SIZE], array_slice(getimagesizefromstring($png), 0, 2));
    }

    /**
     * The black and white squares, read from the pixels, are the ones PHP
     * 7.4.33 drew for the same badge: a reader scans the same link.
     */
    public function testTheQrCodeOfABadgeIsTheOneDrawnByPhp74(): void
    {
        $modules = $this->modulesOf(QrCodePng::fromText('https://membres.example.org/sw/in/h6maopiHmpmpna2E'));

        $this->assertCount(41, $modules);
        $this->assertSame('#######..#.#.#..#..###.#.##..#.#..#######', $modules[0]);
        $this->assertSame('13add6297b0c422248800de66bf4edc8', md5(implode("\n", $modules) . "\n"));
    }

    /**
     * The squares of a QR code, one string per row ("#" for black), read at
     * the center of each square. Its top left corner is a 7 squares wide
     * black line, which gives the size of a square.
     *
     * @return string[]
     */
    private function modulesOf(string $png): array
    {
        $image = imagecreatefromstring($png);
        $isBlack = static function (float $x, float $y) use ($image): bool {
            return imagecolorsforindex($image, imagecolorat($image, (int) $x, (int) $y))['red'] < 128;
        };

        $margin = 0;
        while (!$isBlack($margin, $margin)) {
            ++$margin;
        }
        $corner = 0;
        while ($isBlack($margin + $corner, $margin)) {
            ++$corner;
        }
        $square = $corner / 7;

        $rows = [];
        for ($y = $margin + $square / 2; $y < imagesy($image) - $margin; $y += $square) {
            $row = '';
            for ($x = $margin + $square / 2; $x < imagesx($image) - $margin; $x += $square) {
                $row .= $isBlack($x, $y) ? '#' : '.';
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
