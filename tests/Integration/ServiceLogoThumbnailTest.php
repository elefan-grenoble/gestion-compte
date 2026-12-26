<?php

namespace App\Tests\Integration;

use Liip\ImagineBundle\Model\Binary;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The logo of a service, shown on the profile and authorization pages, is an
 * image resized by GD, whose images are objects and no longer resources on
 * PHP 8.
 *
 * @internal
 */
class ServiceLogoThumbnailTest extends KernelTestCase
{
    /**
     * @dataProvider formats
     */
    public function testALogoIsCroppedToASquareAndKeepsItsColors(string $format): void
    {
        static::bootKernel();

        // 400 x 200: the center is red, the 100 pixels on each side are blue.
        $image = imagecreatetruecolor(400, 200);
        imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
        imagefilledrectangle($image, 100, 0, 299, 199, imagecolorallocate($image, 255, 0, 0));
        ob_start();
        ('image' . $format)($image);
        $logo = ob_get_clean();

        $thumbnail = static::$container->get('liip_imagine.filter.manager')
            ->applyFilter(new Binary($logo, 'image/' . $format, $format), 'service_logo')
        ;

        $this->assertSame('image/' . $format, $thumbnail->getMimeType());
        $this->assertSame([120, 120], array_slice(getimagesizefromstring($thumbnail->getContent()), 0, 2));
        $result = imagecreatefromstring($thumbnail->getContent());
        foreach ([[10, 60], [60, 60], [110, 60]] as [$x, $y]) {
            $color = imagecolorsforindex($result, imagecolorat($result, $x, $y));
            $this->assertGreaterThan(200, $color['red'], sprintf('Red at %d,%d: the sides are cropped.', $x, $y));
            $this->assertLessThan(60, $color['blue']);
        }
    }

    public function formats(): array
    {
        return ['PNG' => ['png'], 'JPEG' => ['jpeg'], 'GIF' => ['gif']];
    }
}
