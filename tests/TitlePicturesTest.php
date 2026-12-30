<?php

declare(strict_types=1);

use PSN100\Catalog\TitlePictures;
use PSN100\Image\ImageDownloader;
use PSN100\Image\PsnImageRegistry;
use PSN100\Image\PsnImageResolver;
use PSN100\Image\PsnImageType;

require_once __DIR__ . '/FakePictureServer.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/TemporaryImageDirectory.php';

final class TitlePicturesTest extends MysqlTestCase
{
    private const string URL = 'https://example.test/icon.png';

    private FakePictureServer $server;

    private TemporaryImageDirectory $images;

    /** @var list<string> */
    private array $log = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->server = new FakePictureServer();
        $this->images = new TemporaryImageDirectory();
        $this->log = [];
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->images->delete();
    }

    public function testAPictureIsOnlyDownloadedWhenItIsNeeded(): void
    {
        $filename = $this->resolve(null, mayHaveChanged: false);
        $this->assertSame(FakePictureServer::filename(self::URL), $filename);
        $this->assertSame(['trophy/' . $filename], $this->images->files());
        $this->assertCount(1, $this->server->takeUrls());

        $this->assertSame($filename, $this->resolve($filename, mayHaveChanged: false));
        $this->assertCount(0, $this->server->takeUrls());

        $this->assertSame($filename, $this->resolve($filename, mayHaveChanged: true));
        $this->assertCount(1, $this->server->takeUrls());

        // Somebody has deleted the file.
        unlink($this->images->path . 'trophy/' . $filename);
        $this->assertSame($filename, $this->resolve($filename, mayHaveChanged: false));
        $this->assertSame(['trophy/' . $filename], $this->images->files());
        $this->assertSame([], $this->log);
    }

    public function testAPictureInUseStaysWhenItCanNotBeDownloaded(): void
    {
        $filename = $this->resolve(null, mayHaveChanged: true);

        foreach ([null, '<html>Not a picture</html>'] as $contents) {
            $this->server->contents[self::URL] = $contents;
            $this->log = [];

            $this->assertSame($filename, $this->resolve($filename, mayHaveChanged: true));
            $this->assertSame(['Unable to download the icon from "https://example.test/icon.png".'], $this->log);
        }
    }

    public function testThePlaceholderIsUsedWhenThereIsNoPicture(): void
    {
        $this->server->contents[self::URL] = null;

        $this->assertSame(PsnImageType::NO_FILE, $this->resolve(null, mayHaveChanged: true));
        $this->assertCount(1, $this->log);

        // Every scan tries again, but the log only says it once.
        $this->assertSame(PsnImageType::NO_FILE, $this->resolve(PsnImageType::NO_FILE, mayHaveChanged: false));
        $this->assertCount(2, $this->server->urls);
        $this->assertCount(1, $this->log);

        // A file that is gone can't be shown either.
        $this->assertSame(PsnImageType::NO_FILE, $this->resolve('deleted.png', mayHaveChanged: false));
    }

    public function testAPictureThatCanNotBeSavedDoesNotStopTheUpdate(): void
    {
        rmdir($this->images->path . 'trophy');

        $this->assertSame(PsnImageType::NO_FILE, $this->resolve(null, mayHaveChanged: true));
        $this->assertStringContainsString('Unable to save the icon: Unable to write "', $this->log[0]);
    }

    private function resolve(?string $storedFilename, bool $mayHaveChanged): string
    {
        return new TitlePictures(
            new ImageDownloader($this->server),
            new PsnImageResolver(new PsnImageRegistry($this->database), $this->images->open()),
            function (string $message): void {
                $this->log[] = $message;
            }
        )->resolve(PsnImageType::Trophy, self::URL, 'the icon', $storedFilename, $mayHaveChanged);
    }
}
