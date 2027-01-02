<?php

declare(strict_types=1);

use PSN100\Image\GdDecoder;

require_once __DIR__ . '/PsnImageTestArtwork.php';
require_once __DIR__ . '/TestCase.php';

final class GdDecoderTest extends TestCase
{
    public function testAColourProfileThatIsWrongIsNotMentionedInTheLog(): void
    {
        $png = PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(64, 64));
        $withProfile = self::addChunk($png, 'iCCP', "Profile\0\0" . gzcompress('wrong'));
        $code = <<<'PHP'
            require $argv[1];
            $image = PSN100\Image\GdDecoder::decode(stream_get_contents(STDIN));
            echo $image === null ? 'null' : imagesx($image);
            PHP;
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, dirname(__DIR__) . '/wwwroot/autoload.php'],
            [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]],
            $pipes
        );
        fwrite($pipes[0], $withProfile);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        proc_close($process);

        $this->assertSame('64', $output);
    }

    public function testThePixelsStayTheSame(): void
    {
        $icon = PsnImageTestArtwork::icon(64, 64, transparentCorners: true);
        $palette = imagecreate(64, 64);
        imagecolorallocatealpha($palette, 10, 20, 30, 100);
        imagefilledrectangle($palette, 0, 0, 63, 31, imagecolorallocate($palette, 200, 100, 0));

        foreach ([PsnImageTestArtwork::png($icon), PsnImageTestArtwork::png($palette)] as $png) {
            $expected = imagecreatefromstring($png);
            $actual = GdDecoder::decode(self::addChunk($png, 'tEXt', "Comment\0Win a race"));

            $this->assertSame(self::readPixels($expected), self::readPixels($actual));
        }
    }

    public function testADamagedPngIsNotAPicture(): void
    {
        $png = PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(64, 64));

        foreach ([substr($png, 0, 8), substr($png, 0, 12), substr($png, 0, 20), substr($png, 0, 8) . "\xFF\xFF\xFF\xFFIHDR"] as $contents) {
            $this->assertSame(null, GdDecoder::decode($contents));
        }
    }

    public function testAnythingElseIsNotAPicture(): void
    {
        $this->assertSame(null, GdDecoder::decode(''));
        $this->assertSame(null, GdDecoder::decode('Not a picture'));
    }

    /**
     * Puts a chunk where a PNG has its metadata, after the 33 bytes of the signature and the header.
     */
    private static function addChunk(string $png, string $name, string $contents): string
    {
        $chunk = pack('N', strlen($contents)) . $name . $contents . pack('N', crc32($name . $contents));

        return substr_replace($png, $chunk, 33, 0);
    }

    /**
     * @return list<list<int>>
     */
    private static function readPixels(GdImage $image): array
    {
        imagepalettetotruecolor($image);

        return array_map(
            static fn (int $y): array => array_map(
                static fn (int $x): int => (int) imagecolorat($image, $x, $y),
                range(0, imagesx($image) - 1)
            ),
            range(0, imagesy($image) - 1)
        );
    }
}
