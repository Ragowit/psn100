<?php

declare(strict_types=1);

use PSN100\Image\PsnImageAnalyzer;
use PSN100\Image\PsnImageComparison;
use PSN100\Image\PsnImageEncoding;
use PSN100\Image\PsnImageFingerprint;
use PSN100\Image\PsnImageResolver;
use PSN100\Image\PsnImageType;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/../wwwroot/classes/TrophyImageDownloader.php';

final class PsnImageResolverTest extends TestCase
{
    private PDO $database;
    private string $root;
    private string $trophyDirectory;
    private PsnImageResolver $resolver;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        self::createRegistryTables($this->database);

        $this->root = sys_get_temp_dir() . '/psn100-image-resolver-' . uniqid('', true) . '/';
        $this->trophyDirectory = $this->root . 'trophy/';
        mkdir($this->trophyDirectory, 0777, true);

        $this->resolver = PsnImageResolver::fromDatabase($this->database);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '*/{,.}*', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach (glob($this->root . '*') ?: [] as $directory) {
            rmdir($directory);
        }
        rmdir($this->root);
    }

    public static function createRegistryTables(PDO $database): void
    {
        $database->exec(
            'CREATE TABLE psn100_image (
                image_type TEXT NOT NULL,
                filename TEXT NOT NULL,
                width INTEGER NOT NULL,
                height INTEGER NOT NULL,
                dhash TEXT NOT NULL,
                encoding TEXT NOT NULL,
                byte_size INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (image_type, filename)
            )'
        );
        $database->exec(
            'CREATE TABLE psn100_image_variant (
                image_type TEXT NOT NULL,
                pixel_md5 TEXT NOT NULL,
                filename TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (image_type, pixel_md5)
            )'
        );
    }

    public function testEncodingDetection(): void
    {
        $artwork = PsnImageTestArtwork::icon(32, 32);

        $this->assertSame(PsnImageEncoding::Png, PsnImageEncoding::detect(PsnImageTestArtwork::png($artwork)));
        $this->assertSame(PsnImageEncoding::PngPalette, PsnImageEncoding::detect(PsnImageTestArtwork::palettePng($artwork)));
        $this->assertSame(PsnImageEncoding::Jpeg, PsnImageEncoding::detect(PsnImageTestArtwork::jpeg($artwork, 80)));
        $this->assertSame(PsnImageEncoding::Webp, PsnImageEncoding::detect(PsnImageTestArtwork::webp($artwork)));
        $this->assertSame(PsnImageEncoding::Other, PsnImageEncoding::detect('not an image'));
    }

    public function testBestVariantRule(): void
    {
        $png = new PsnImageFingerprint(240, 240, PsnImageEncoding::Png, str_repeat('a', 32), str_repeat('0', 16), 80_000);
        $smallJpeg = new PsnImageFingerprint(240, 240, PsnImageEncoding::Jpeg, str_repeat('b', 32), str_repeat('0', 16), 12_000);
        $largeJpeg = new PsnImageFingerprint(240, 240, PsnImageEncoding::Jpeg, str_repeat('c', 32), str_repeat('0', 16), 20_000);

        $this->assertTrue($png->isBetterThan(PsnImageEncoding::Jpeg, 20_000));
        $this->assertTrue($png->isBetterThan(PsnImageEncoding::PngPalette, 90_000));
        $this->assertFalse($smallJpeg->isBetterThan(PsnImageEncoding::Png, 80_000));
        $this->assertTrue($largeJpeg->isBetterThan(PsnImageEncoding::Jpeg, 12_000));
        $this->assertFalse($smallJpeg->isBetterThan(PsnImageEncoding::Jpeg, 20_000));
        // Ties keep the stored file, even if the new PNG is larger (e.g. extra metadata).
        $this->assertFalse($png->isBetterThan(PsnImageEncoding::Png, 70_000));
    }

    public function testImageTypeFromDirectory(): void
    {
        $this->assertSame(PsnImageType::Trophy, PsnImageType::fromDirectory('/home/psn100/public_html/img/trophy/'));
        $this->assertSame(PsnImageType::Title, PsnImageType::fromDirectory('/home/psn100/public_html/img/title'));
        $this->assertSame(null, PsnImageType::fromDirectory('/home/psn100/public_html/img/avatar/'));
    }

    public function testAnalyzerTreatsReencodedVariantsAsSameImage(): void
    {
        $analyzer = new PsnImageAnalyzer();
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $original = PsnImageTestArtwork::png($artwork);

        $this->assertTrue($analyzer->isSameImage($original, PsnImageTestArtwork::jpeg($artwork, 75)));
        $this->assertTrue($analyzer->isSameImage($original, $original));

        // PSN serves palette PNGs for icons with few colours, where quantisation is (almost)
        // lossless. GD's own quantiser is too crude to stand in for it on smooth artwork.
        $flat = PsnImageTestArtwork::flatIcon(240, 240);
        $this->assertTrue($analyzer->isSameImage(PsnImageTestArtwork::png($flat), PsnImageTestArtwork::palettePng($flat)));
    }

    public function testAnalyzerKeepsSeriesIconsWithADifferentNumberApart(): void
    {
        $analyzer = new PsnImageAnalyzer();
        $levelOne = PsnImageTestArtwork::flatIcon(240, 240, label: 'LEVEL 1');
        $levelTwo = PsnImageTestArtwork::flatIcon(240, 240, label: 'LEVEL 2');

        $comparison = $analyzer->compare(PsnImageTestArtwork::png($levelOne), PsnImageTestArtwork::png($levelTwo));
        $this->assertTrue($comparison !== null);
        $this->assertFalse($comparison->isSameImage(), $comparison->describe());
        $this->assertFalse($analyzer->isSameImage(
            PsnImageTestArtwork::png($levelOne),
            PsnImageTestArtwork::jpeg($levelTwo, 75),
        ));
    }

    public function testAnalyzerKeepsRecolouredTiersApart(): void
    {
        $analyzer = new PsnImageAnalyzer();
        // Same luminance (about 128), different hue: a bronze and a teal version of one icon.
        $bronze = PsnImageTestArtwork::flatIcon(240, 240, emblem: [205, 105, 50], emblemDivisor: 8);
        $teal = PsnImageTestArtwork::flatIcon(240, 240, emblem: [50, 165, 140], emblemDivisor: 8);

        $comparison = $analyzer->compare(PsnImageTestArtwork::png($bronze), PsnImageTestArtwork::png($teal));
        $this->assertTrue($comparison !== null);
        $this->assertFalse($comparison->isSameImage(), $comparison->describe());
        // PSNR and the luminance blocks alone cannot tell them apart; the colour window can.
        $this->assertTrue($comparison->psnrOnBlack >= PsnImageComparison::MIN_PSNR_DB, $comparison->describe());
        $this->assertTrue($comparison->maxBlockLumaOnBlack <= PsnImageComparison::MAX_BLOCK_LUMA_DIFFERENCE, $comparison->describe());
        $this->assertTrue($comparison->maxLocalColorOnBlack > PsnImageComparison::MAX_LOCAL_COLOR_DIFFERENCE, $comparison->describe());
    }

    public function testAnalyzerKeepsLocalEditsApart(): void
    {
        $analyzer = new PsnImageAnalyzer();
        $original = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240));
        $edited = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240, withBadge: true));

        $comparison = $analyzer->compare($original, $edited);

        $this->assertTrue($comparison !== null);
        $this->assertFalse($comparison->isSameImage(), $comparison->describe());
        $this->assertFalse($analyzer->isSameImage(
            $original,
            PsnImageTestArtwork::jpeg(PsnImageTestArtwork::icon(240, 240, withBadge: true), 75),
        ));
    }

    public function testAnalyzerKeepsDifferentSizesApart(): void
    {
        $analyzer = new PsnImageAnalyzer();
        $ps4 = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240));
        $ps5 = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(512, 512));

        $this->assertSame(null, $analyzer->compare($ps4, $ps5));
        $this->assertFalse($analyzer->isSameImage($ps4, $ps5));
    }

    public function testAnalyzerComparesTransparentArtworkFlattenedOnWhite(): void
    {
        $analyzer = new PsnImageAnalyzer();
        $artwork = PsnImageTestArtwork::icon(240, 240, transparentCorners: true);
        $flattened = PsnImageTestArtwork::flattenOnWhite($artwork);

        $this->assertTrue($analyzer->isSameImage(
            PsnImageTestArtwork::png($artwork),
            PsnImageTestArtwork::jpeg($flattened, 80),
        ));
    }

    public function testFingerprintDescribesImage(): void
    {
        $contents = PsnImageTestArtwork::jpeg(PsnImageTestArtwork::icon(320, 176), 80);
        $fingerprint = (new PsnImageAnalyzer())->fingerprint($contents);

        $this->assertTrue($fingerprint !== null);
        $this->assertSame(320, $fingerprint->width);
        $this->assertSame(176, $fingerprint->height);
        $this->assertSame(PsnImageEncoding::Jpeg, $fingerprint->encoding);
        $this->assertSame(strlen($contents), $fingerprint->byteSize);
        $this->assertTrue((bool) preg_match('/^[0-9a-f]{16}$/', $fingerprint->dHash));
        $this->assertSame((new ImageHashCalculator())->calculate($contents), $fingerprint->pixelMd5);
        $this->assertSame(null, (new PsnImageAnalyzer())->fingerprint('garbage'));
    }

    public function testNewImageIsStoredUnderItsPixelHash(): void
    {
        $png = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240));

        $filename = $this->store($png);

        $this->assertSame((new ImageHashCalculator())->calculate($png) . '.png', $filename);
        $this->assertSame($png, file_get_contents($this->trophyDirectory . $filename));
        $this->assertSame(1, $this->countRows('psn100_image'));
        $this->assertSame(1, $this->countRows('psn100_image_variant'));
    }

    public function testJpegVariantResolvesToCurrentPngFile(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $png = PsnImageTestArtwork::png($artwork);
        $jpeg = PsnImageTestArtwork::jpeg($artwork, 80);

        $pngFilename = $this->store($png);
        $resolved = $this->store($jpeg, $pngFilename);

        $this->assertSame($pngFilename, $resolved);
        $this->assertSame($png, file_get_contents($this->trophyDirectory . $pngFilename), 'Best variant must be kept.');
        $this->assertCount(1, $this->filesOnDisk());
        $this->assertSame(2, $this->countRows('psn100_image_variant'));

        // Served again later, without knowing the current filename: resolved via the variant table.
        $this->assertSame($pngFilename, $this->store($jpeg));
        $this->assertCount(1, $this->filesOnDisk());
    }

    public function testSimilarArtworkOfAnotherTrophyIsNotMerged(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $this->store(PsnImageTestArtwork::png($artwork));

        // Same artwork re-encoded, but for a trophy without that file: never matched by
        // similarity, so it gets its own file.
        $this->store(PsnImageTestArtwork::jpeg($artwork, 90));

        $this->assertCount(2, $this->filesOnDisk());
    }

    public function testCurrentFileIsKeptOverAKnownVariantElsewhere(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $png = PsnImageTestArtwork::png($artwork);
        $jpeg = PsnImageTestArtwork::jpeg($artwork, 80);

        $first = $this->store($png);
        $this->assertSame($first, $this->store($jpeg, $first));

        // Another trophy already shows the same picture from an older, lower-quality copy.
        $other = PsnImageTestArtwork::jpeg($artwork, 60);
        $otherFilename = $this->store($other);
        $this->assertTrue($otherFilename !== $first);

        // When PSN now serves it the JPEG known as a variant of the first file, it keeps
        // its own filename instead of moving to the first file (no history entry).
        $this->assertSame($otherFilename, $this->store($jpeg, $otherFilename));
    }

    public function testSeriesIconOfAnotherLevelGetsNewFilename(): void
    {
        $levelOne = $this->store(PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(240, 240, label: 'LEVEL 1')));
        $levelTwo = $this->store(PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(240, 240, label: 'LEVEL 2')), $levelOne);

        $this->assertTrue($levelOne !== $levelTwo);
        $this->assertCount(2, $this->filesOnDisk());
    }

    public function testBetterVariantReplacesFileContentsButKeepsFilename(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $png = PsnImageTestArtwork::png($artwork);
        $jpeg = PsnImageTestArtwork::jpeg($artwork, 80);

        $jpegFilename = $this->store($jpeg);
        $resolved = $this->store($png, $jpegFilename);

        $this->assertSame($jpegFilename, $resolved);
        $this->assertSame($png, file_get_contents($this->trophyDirectory . $jpegFilename));
        $this->assertCount(1, $this->filesOnDisk());
        $encoding = $this->database->prepare('SELECT encoding FROM psn100_image WHERE filename = :filename');
        $encoding->execute([':filename' => $jpegFilename]);
        $this->assertSame('png', $encoding->fetchColumn());
    }

    public function testChangedArtworkGetsNewFilename(): void
    {
        $original = $this->store(PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240)));
        $edited = $this->store(
            PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240, withBadge: true)),
            $original,
        );

        $this->assertTrue($original !== $edited);
        $this->assertCount(2, $this->filesOnDisk());
    }

    public function testDifferentSizeGetsNewFilename(): void
    {
        $ps4 = $this->store(PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240)));
        $ps5 = $this->store(PsnImageTestArtwork::png(PsnImageTestArtwork::icon(512, 512)), $ps4);

        $this->assertTrue($ps4 !== $ps5);
    }

    public function testUndecodableContentsAreLeftToCaller(): void
    {
        $this->assertSame(
            null,
            $this->resolver->store(PsnImageType::Trophy, $this->trophyDirectory, '.png', 'not an image'),
        );
    }

    public function testDownloaderKeepsFilenameWhenPsnServesJpegVariant(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $responses = [PsnImageTestArtwork::png($artwork), PsnImageTestArtwork::jpeg($artwork, 80)];
        $downloader = new TrophyImageDownloader(
            new ImageHashCalculator(),
            null,
            static function (string $url) use (&$responses): ?string {
                return array_shift($responses);
            },
            $this->resolver,
        );

        $url = 'https://image.api.playstation.com/trophy/np/NPWR00000_00/ICON.PNG';
        $first = $downloader->downloadMandatoryForScan($url, $this->trophyDirectory, 'trophy icon');
        $second = $downloader->downloadMandatoryForScan($url, $this->trophyDirectory, 'trophy icon', $first);

        $this->assertSame($first, $second);
        $this->assertCount(1, $this->filesOnDisk());
    }

    public function testDownloaderFallsBackToLegacyNamingWhenRegistryIsMissing(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $messages = [];
        $png = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(64, 64));
        $downloader = new TrophyImageDownloader(
            new ImageHashCalculator(),
            static function (string $message) use (&$messages): void {
                $messages[] = $message;
            },
            static fn (string $url): string => $png,
            PsnImageResolver::fromDatabase($database),
        );

        $filename = $downloader->downloadMandatoryForRescan('https://example.test/icon.png', $this->trophyDirectory);

        $this->assertSame((new ImageHashCalculator())->calculate($png) . '.png', $filename);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Image registry unavailable', $messages[0]);
    }

    private function store(string $contents, ?string $currentFilename = null): string
    {
        $filename = $this->resolver->store(PsnImageType::Trophy, $this->trophyDirectory, '.png', $contents, $currentFilename);
        $this->assertTrue(is_string($filename));

        return (string) $filename;
    }

    private function countRows(string $table): int
    {
        return (int) $this->database->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }

    /**
     * @return list<string>
     */
    private function filesOnDisk(): array
    {
        return array_values(array_filter(
            scandir($this->trophyDirectory) ?: [],
            static fn (string $name): bool => $name !== '.' && $name !== '..',
        ));
    }
}

/**
 * Generates icon-like test artwork: smooth gradients, flat shapes and text.
 */
final class PsnImageTestArtwork
{
    public static function icon(int $width, int $height, bool $withBadge = false, bool $transparentCorners = false): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $red = (int) (128 + 90 * sin($x / ($width / 14)));
                $green = (int) (128 + 90 * cos($y / ($height / 18)));
                $blue = (int) (128 + 70 * sin(($x + $y) / ($width / 10)));
                $alpha = 0;
                if ($transparentCorners) {
                    $dx = $x - $width / 2;
                    $dy = $y - $height / 2;
                    $alpha = ($dx * $dx + $dy * $dy) > ($width / 2.1) ** 2 ? 127 : 0;
                }
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $red, $green, $blue, $alpha));
            }
        }

        imagealphablending($image, true);
        $scale = intdiv($width, 240) ?: 1;
        imagefilledellipse($image, intdiv($width, 2), intdiv($height, 2), intdiv($width, 3), intdiv($height, 3), imagecolorallocate($image, 30, 60, 160));
        imagestring($image, 5, 10 * $scale, 10 * $scale, 'TROPHY', imagecolorallocate($image, 255, 255, 255));

        if ($withBadge) {
            imagefilledrectangle($image, $width - 40, $height - 40, $width - 16, $height - 16, imagecolorallocate($image, 250, 210, 20));
        }

        return $image;
    }

    /**
     * Icon made of a few flat colours, like most series and tier icons.
     *
     * @param array{int, int, int} $emblem
     */
    public static function flatIcon(
        int $width,
        int $height,
        string $label = 'TROPHY',
        array $emblem = [30, 60, 160],
        int $emblemDivisor = 2,
        int $labelFont = 5,
    ): \GdImage {
        $image = imagecreatetruecolor($width, $height);
        $bands = [[60, 20, 90], [90, 30, 120], [120, 40, 150]];
        foreach ($bands as $index => [$red, $green, $blue]) {
            $top = intdiv($height * $index, count($bands));
            $bottom = intdiv($height * ($index + 1), count($bands)) - 1;
            imagefilledrectangle($image, 0, $top, $width - 1, $bottom, imagecolorallocate($image, $red, $green, $blue));
        }

        imagefilledellipse(
            $image,
            intdiv($width, 2),
            intdiv($height, 2),
            intdiv($width, $emblemDivisor),
            intdiv($height, $emblemDivisor),
            imagecolorallocate($image, $emblem[0], $emblem[1], $emblem[2]),
        );
        imagestring($image, $labelFont, intdiv($width, 2) - 28, $height - 30, $label, imagecolorallocate($image, 255, 255, 255));

        return $image;
    }

    public static function flattenOnWhite(\GdImage $image): \GdImage
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagealphablending($flat, true);
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $flat;
    }

    public static function png(\GdImage $image): string
    {
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    public static function palettePng(\GdImage $image): string
    {
        $copy = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imagetruecolortopalette($copy, false, 256);

        return self::png($copy);
    }

    public static function jpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    public static function webp(\GdImage $image): string
    {
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    }
}
