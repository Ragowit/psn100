<?php

declare(strict_types=1);

use PSN100\Image\PsnImageResolver;
use PSN100\Image\PsnImageType;
use PSN100\ImageHashCalculator;
use PSN100\TrophyImageDownloader;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PsnImageTestArtwork.php';

final class PsnImageResolverTest extends MysqlTestCase
{
    private string $root;
    private string $trophyDirectory;
    private PsnImageResolver $resolver;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/psn100-image-resolver-' . uniqid('', true) . '/';
        $this->trophyDirectory = $this->root . 'trophy/';
        mkdir($this->trophyDirectory, 0777, true);

        $this->resolver = PsnImageResolver::fromDatabase($this->database);
    }

    #[\Override]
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

    public function testImageTypeFromDirectory(): void
    {
        $this->assertSame(PsnImageType::Trophy, PsnImageType::fromDirectory('/home/psn100/public_html/img/trophy/'));
        $this->assertSame(PsnImageType::Title, PsnImageType::fromDirectory('/home/psn100/public_html/img/title'));
        $this->assertSame(null, PsnImageType::fromDirectory('/home/psn100/public_html/img/avatar/'));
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
