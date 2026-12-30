<?php

declare(strict_types=1);

use PSN100\Image\PsnImageRegistry;
use PSN100\Image\PsnImageResolver;
use PSN100\Image\PsnImageType;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PsnImageTestArtwork.php';
require_once __DIR__ . '/TemporaryImageDirectory.php';

final class PsnImageResolverTest extends MysqlTestCase
{
    private const string URL = 'https://image.api.playstation.com/trophy/np/NPWR00000_00/ICON.PNG';

    private TemporaryImageDirectory $images;

    private PsnImageResolver $resolver;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->images = new TemporaryImageDirectory();
        $this->resolver = new PsnImageResolver(new PsnImageRegistry($this->database), $this->images->open());
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->images->delete();
    }

    public function testNewImageIsStoredUnderItsPixelHash(): void
    {
        // Two pixels: red, and half transparent green.
        $image = imagecreatetruecolor(2, 1);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagesetpixel($image, 0, 0, imagecolorallocate($image, 255, 0, 0));
        imagesetpixel($image, 1, 0, imagecolorallocatealpha($image, 0, 255, 0, 64));
        $png = PsnImageTestArtwork::png($image);

        $filename = $this->store($png);

        $this->assertSame(md5("\xFF\x00\x00\xFF" . "\x00\xFF\x00\x7E") . '.png', $filename);
        $this->assertSame($png, $this->contentsOf($filename));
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
        $this->assertSame($png, $this->contentsOf($pngFilename), 'Best variant must be kept.');
        $this->assertCount(1, $this->images->files());
        $this->assertSame(2, $this->countRows('psn100_image_variant'));

        // Served again later, without knowing the current filename: resolved via the variant table.
        $this->assertSame($pngFilename, $this->store($jpeg));
        $this->assertCount(1, $this->images->files());
    }

    public function testSimilarArtworkOfAnotherTrophyIsNotMerged(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $this->store(PsnImageTestArtwork::png($artwork));

        // Same artwork re-encoded, but for a trophy without that file: never matched by
        // similarity, so it gets its own file.
        $this->store(PsnImageTestArtwork::jpeg($artwork, 90));

        $this->assertCount(2, $this->images->files());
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
        $this->assertCount(2, $this->images->files());
    }

    public function testBetterVariantReplacesFileContentsButKeepsFilename(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $png = PsnImageTestArtwork::png($artwork);
        $jpeg = PsnImageTestArtwork::jpeg($artwork, 80);

        $jpegFilename = $this->store($jpeg);
        $resolved = $this->store($png, $jpegFilename);

        $this->assertSame($jpegFilename, $resolved);
        $this->assertSame($png, $this->contentsOf($jpegFilename));
        $this->assertCount(1, $this->images->files());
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
        $this->assertCount(2, $this->images->files());
    }

    public function testDifferentSizeGetsNewFilename(): void
    {
        $ps4 = $this->store(PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240)));
        $ps5 = $this->store(PsnImageTestArtwork::png(PsnImageTestArtwork::icon(512, 512)), $ps4);

        $this->assertTrue($ps4 !== $ps5);
    }

    public function testTheExtensionIsTheOneThatSonyUsesOrPng(): void
    {
        $names = ['a.JPG' => 'jpg', 'b.jpeg?w=440' => 'jpg', 'c.gif' => 'gif', 'd.PNG' => 'png', 'e.php' => 'png', 'f' => 'png'];

        foreach ($names as $name => $extension) {
            $picture = PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(64, 64, label: $name));
            $filename = $this->resolver->store(PsnImageType::Trophy, 'https://example.test/' . $name, $picture);

            $this->assertSame($extension, pathinfo((string) $filename, PATHINFO_EXTENSION));
        }
    }

    public function testAMissingFileIsWrittenAgain(): void
    {
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $png = PsnImageTestArtwork::png($artwork);
        $filename = $this->store($png);
        $jpeg = PsnImageTestArtwork::jpeg($artwork, 80);
        $this->store($jpeg, $filename);
        unlink($this->images->path . 'trophy/' . $filename);

        // Known as a variant of the file that is gone, so it takes its place.
        $this->assertSame($filename, $this->store($jpeg, $filename));
        $this->assertSame($jpeg, $this->contentsOf($filename));
        $this->assertTrue($this->resolver->hasFile(PsnImageType::Trophy, $filename));
        $this->assertFalse($this->resolver->hasFile(PsnImageType::Trophy, PsnImageType::NO_FILE));
        $this->assertFalse($this->resolver->hasFile(PsnImageType::Trophy, ''));
        $this->assertFalse($this->resolver->hasFile(PsnImageType::Title, $filename));
    }

    public function testContentsThatAreNotAPictureAreLeftToTheCaller(): void
    {
        $this->assertSame(null, $this->resolver->store(PsnImageType::Trophy, self::URL, 'not an image'));
        $this->assertSame([], $this->images->files());
    }

    private function store(string $contents, ?string $currentFilename = null): string
    {
        return $this->resolver->store(PsnImageType::Trophy, self::URL, $contents, $currentFilename)
            ?? $this->fail('Expected the picture to be stored.');
    }

    private function contentsOf(string $filename): string
    {
        return (string) file_get_contents($this->images->path . 'trophy/' . $filename);
    }

    private function countRows(string $table): int
    {
        return (int) $this->database->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }
}
