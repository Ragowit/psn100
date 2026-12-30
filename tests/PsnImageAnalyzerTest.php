<?php

declare(strict_types=1);

use PSN100\Image\PsnImageAnalyzer;
use PSN100\Image\PsnImageComparison;
use PSN100\Image\PsnImageEncoding;
use PSN100\Image\PsnImageFingerprint;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/PsnImageTestArtwork.php';

final class PsnImageAnalyzerTest extends TestCase
{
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
        $png = new PsnImageFingerprint(PsnImageEncoding::Png, str_repeat('a', 32), 80_000);
        $smallJpeg = new PsnImageFingerprint(PsnImageEncoding::Jpeg, str_repeat('b', 32), 12_000);
        $largeJpeg = new PsnImageFingerprint(PsnImageEncoding::Jpeg, str_repeat('c', 32), 20_000);

        $this->assertTrue($png->isBetterThan(PsnImageEncoding::Jpeg, 20_000));
        $this->assertTrue($png->isBetterThan(PsnImageEncoding::PngPalette, 90_000));
        $this->assertFalse($smallJpeg->isBetterThan(PsnImageEncoding::Png, 80_000));
        $this->assertTrue($largeJpeg->isBetterThan(PsnImageEncoding::Jpeg, 12_000));
        $this->assertFalse($smallJpeg->isBetterThan(PsnImageEncoding::Jpeg, 20_000));
        // Ties keep the stored file, even if the new PNG is larger (e.g. extra metadata).
        $this->assertFalse($png->isBetterThan(PsnImageEncoding::Png, 70_000));
    }

    public function testTreatsReencodedVariantsAsSameImage(): void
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

    public function testKeepsSeriesIconsWithADifferentNumberApart(): void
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

    public function testKeepsRecolouredTiersApart(): void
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

    public function testKeepsLocalEditsApart(): void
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

    public function testKeepsDifferentSizesApart(): void
    {
        $analyzer = new PsnImageAnalyzer();
        $ps4 = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240));
        $ps5 = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(512, 512));

        $this->assertSame(null, $analyzer->compare($ps4, $ps5));
        $this->assertFalse($analyzer->isSameImage($ps4, $ps5));
    }

    public function testComparesTransparentArtworkFlattenedOnWhite(): void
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
        $analyzer = new PsnImageAnalyzer();
        $contents = PsnImageTestArtwork::jpeg(PsnImageTestArtwork::icon(320, 176), 80);
        $fingerprint = $analyzer->fingerprint($contents);

        $this->assertTrue($fingerprint !== null);
        $this->assertSame(PsnImageEncoding::Jpeg, $fingerprint->encoding);
        $this->assertSame(strlen($contents), $fingerprint->byteSize);
        // Only the pixels count, not how they are saved.
        $this->assertSame(
            $analyzer->fingerprint(PsnImageTestArtwork::png(imagecreatefromstring($contents)))?->pixelMd5,
            $fingerprint->pixelMd5
        );
        $this->assertSame(null, $analyzer->fingerprint('garbage'));

        // GD can't read what is left of this picture, but a browser shows the upper half.
        $half = substr($contents, 0, 20);
        $this->assertSame(md5($half), $analyzer->fingerprint($half)?->pixelMd5);
    }
}
