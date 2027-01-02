<?php

declare(strict_types=1);

use PSN100\Image\Thumbnail;

require_once __DIR__ . '/PsnImageTestArtwork.php';
require_once __DIR__ . '/TestCase.php';

final class ThumbnailTest extends TestCase
{
    private const int TRANSPARENT = 127;

    public function testAThumbnailHasTheAddressOfItsPictureInAnotherFolder(): void
    {
        $this->assertSame('/thumbnail/trophy/0a.png', Thumbnail::getPath('/img/trophy/0a.png'));
        $this->assertSame('/thumbnail/avatar/0a.jpg', Thumbnail::getPath('/img/avatar/0a.jpg'));
    }

    public function testThePlaceholderForAMissingPictureHasNoThumbnail(): void
    {
        $this->assertSame('/img/missing-ps4-trophy.png', Thumbnail::getPath('/img/missing-ps4-trophy.png'));
    }

    public function testALargePictureGetsSmallerAndKeepsItsProportions(): void
    {
        foreach (
            [
                [[512, 512], [320, 320]],
                [[440, 440], [320, 320]],
                [[321, 321], [320, 320]],
                [[640, 352], [320, 176]],
                [[300, 600], [160, 320]],
                // There is always something to see.
                [[2000, 2], [320, 1]],
                [[2, 2000], [1, 320]],
            ] as [[$width, $height], $expected]
        ) {
            $picture = PsnImageTestArtwork::png(imagecreatetruecolor($width, $height));

            $this->assertSame([...$expected, IMAGETYPE_WEBP], self::readSize(Thumbnail::create($picture)));
        }
    }

    public function testASmallPictureKeepsItsSize(): void
    {
        foreach ([[320, 320], [320, 176], [240, 240], [1, 1]] as [$width, $height]) {
            $picture = PsnImageTestArtwork::png(imagecreatetruecolor($width, $height));

            $this->assertSame([$width, $height, IMAGETYPE_WEBP], self::readSize(Thumbnail::create($picture)));
        }
    }

    public function testAThumbnailLooksLikeItsPictureAndTakesLessSpace(): void
    {
        $icon = PsnImageTestArtwork::icon(512, 512, withBadge: true);

        foreach (
            [
                PsnImageTestArtwork::png($icon),
                PsnImageTestArtwork::jpeg($icon, 95),
                PsnImageTestArtwork::webp($icon),
            ] as $contents
        ) {
            $thumbnail = (string) Thumbnail::create($contents);
            $expected = imagescale($icon, 320, 320);

            $this->assertTrue(strlen($thumbnail) < strlen($contents));
            $this->assertTrue(self::measureDifference($expected, self::open($thumbnail)) < 3);
        }
    }

    public function testWhatIsTransparentStaysTransparent(): void
    {
        $icon = PsnImageTestArtwork::icon(512, 512, transparentCorners: true);

        // One with a byte for each colour and the opacity, and one with a palette.
        foreach ([PsnImageTestArtwork::png($icon), self::gifWithATransparentTopHalf()] as $contents) {
            $thumbnail = self::open(Thumbnail::create($contents));

            $this->assertSame(self::TRANSPARENT, imagecolorat($thumbnail, 2, 2) >> 24);
            $this->assertSame(0, imagecolorat($thumbnail, 160, 200) >> 24);
        }
    }

    public function testThereIsNoThumbnailOfAnythingButAPicture(): void
    {
        $this->assertSame(null, Thumbnail::create(''));
        $this->assertSame(null, Thumbnail::create('<html><body>Service Unavailable</body></html>'));
    }

    public function testThereAreNoThumbnailsWhenGdCannotWriteWebp(): void
    {
        $script = sprintf(
            'require %s; ob_start(); imagepng(imagecreatetruecolor(1, 1));'
                . ' var_dump(PSN100\Image\Thumbnail::create(ob_get_clean()));',
            var_export(dirname(__DIR__) . '/wwwroot/autoload.php', true)
        );
        $php = escapeshellarg(PHP_BINARY) . ' -d disable_functions=imagewebp -r ' . escapeshellarg($script);

        $this->assertSame("NULL\n", shell_exec("{$php} 2>&1"));
    }

    private static function gifWithATransparentTopHalf(): string
    {
        $image = imagecreate(512, 512);
        imagecolortransparent($image, imagecolorallocate($image, 1, 2, 3));
        imagefilledrectangle($image, 0, 256, 511, 511, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagegif($image);

        return (string) ob_get_clean();
    }

    private static function open(?string $contents): GdImage
    {
        return imagecreatefromstring((string) $contents) ?: throw new RuntimeException('Not a picture.');
    }

    /**
     * @return array{int, int, int} width, height and type
     */
    private static function readSize(?string $contents): array
    {
        return array_slice(getimagesizefromstring((string) $contents) ?: [], 0, 3);
    }

    /**
     * @return float how much a colour in one of the pictures differs from the other, where black and white is 255
     */
    private static function measureDifference(GdImage $first, GdImage $second): float
    {
        $sum = 0;

        for ($y = 0; $y < imagesy($first); $y++) {
            for ($x = 0; $x < imagesx($first); $x++) {
                [$a, $b] = [imagecolorat($first, $x, $y), imagecolorat($second, $x, $y)];

                foreach ([16, 8, 0] as $shift) {
                    $sum += abs(($a >> $shift & 0xFF) - ($b >> $shift & 0xFF));
                }
            }
        }

        return $sum / 3 / imagesx($first) / imagesy($first);
    }
}
