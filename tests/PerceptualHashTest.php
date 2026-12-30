<?php

declare(strict_types=1);

use PSN100\Image\PerceptualHash;

require_once __DIR__ . '/PsnImageTestArtwork.php';
require_once __DIR__ . '/TestCase.php';

final class PerceptualHashTest extends TestCase
{
    /** Avatars that differ by no more than this are the same to PlayerAvatarSynchronizer. */
    private const int SAME_PICTURE = 10;

    public function testTheHashOfAPictureNeverChanges(): void
    {
        // As many pixels as the hash compares, so nothing is lost when the picture is scaled down. The hashes
        // of a million avatars are stored, and must be found again.
        $image = imagecreatetruecolor(9, 8);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 9; $x++) {
                $value = 20 * (($x + $y) % 4);
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 200 - $value, $value, 80, $x === $y ? 60 : 0));
            }
        }

        $this->assertSame(
            '11224488112244888040201008040201971a47',
            PerceptualHash::calculate(PsnImageTestArtwork::png($image))
        );
    }

    public function testAPictureInAnotherSizeOrFormatIsRecognised(): void
    {
        $avatar = PsnImageTestArtwork::icon(440, 440);
        $smaller = imagecreatetruecolor(128, 128);
        imagecopyresampled($smaller, $avatar, 0, 0, 0, 0, 128, 128, 440, 440);
        $hash = $this->hash(PsnImageTestArtwork::png($avatar));

        foreach (
            [
                PsnImageTestArtwork::jpeg($avatar, 80),
                PsnImageTestArtwork::webp($avatar),
                PsnImageTestArtwork::png($smaller),
            ] as $variant
        ) {
            $this->assertTrue($this->distance($hash, $variant) <= self::SAME_PICTURE);
        }
    }

    public function testOtherPicturesAreKeptApart(): void
    {
        $hash = $this->hash(PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(240, 240)));

        $this->assertTrue($this->distance(
            $hash,
            PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240))
        ) > self::SAME_PICTURE);
        // The same shapes, and only the colour is another one.
        $this->assertTrue($this->distance(
            $hash,
            PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(240, 240, emblem: [240, 30, 20]))
        ) > self::SAME_PICTURE);
    }

    public function testADistanceCountsTheDifferentBits(): void
    {
        $hash = str_repeat('0', 38);

        $this->assertSame(0, PerceptualHash::distance($hash, $hash));
        $this->assertSame(1, PerceptualHash::distance($hash, '1' . substr($hash, 1)));
        $this->assertSame(4, PerceptualHash::distance($hash, 'f' . substr($hash, 1)));
        // The last six digits are the colour, which counts double.
        $this->assertSame(8, PerceptualHash::distance($hash, substr($hash, 1) . 'f'));
        // An MD5 from before the hashes were like this.
        $this->assertSame(PHP_INT_MAX, PerceptualHash::distance($hash, str_repeat('0', 32)));
    }

    public function testOnlyPicturesHaveAHash(): void
    {
        $this->assertSame(null, PerceptualHash::calculate(''));
        $this->assertSame(null, PerceptualHash::calculate('<html>Not found</html>'));
    }

    private function hash(string $contents): string
    {
        return PerceptualHash::calculate($contents) ?? $this->fail('Expected a hash.');
    }

    private function distance(string $hash, string $contents): int
    {
        return PerceptualHash::distance($hash, $this->hash($contents));
    }
}
