<?php

declare(strict_types=1);

use PSN100\GdImageProcessor;

require_once __DIR__ . '/TestCase.php';

final class GdImageProcessorTest extends TestCase
{
    public function testGetColorAtReturnsPixelColor(): void
    {
        $image = imagecreatetruecolor(2, 2);
        imagesetpixel($image, 1, 1, 0x123456);

        $this->assertSame(0x123456, new GdImageProcessor()->getColorAt($image, 1, 1));
    }

    public function testGetColorAtThrowsOutsideTheImage(): void
    {
        $image = imagecreatetruecolor(2, 2);

        try {
            (void) new GdImageProcessor()->getColorAt($image, 2, 0);
        } catch (OutOfBoundsException $exception) {
            $this->assertSame('Pixel 2,0 is outside the image.', $exception->getMessage());

            return;
        }

        $this->fail('Expected a pixel outside the image to throw.');
    }
}
