<?php

declare(strict_types=1);

use PSN100\Catalog\CatalogUpdatePlanner;
use PSN100\Catalog\CatalogUpdater;
use PSN100\Catalog\TitlePictures;
use PSN100\Image\ImageDownloader;
use PSN100\Image\PsnImageRegistry;
use PSN100\Image\PsnImageResolver;

require_once __DIR__ . '/FakePictureServer.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';
require_once __DIR__ . '/PsnTitleFixture.php';
require_once __DIR__ . '/TemporaryImageDirectory.php';

/**
 * Tests that save titles from Sony in the catalog, with pictures from a server that doesn't exist.
 */
abstract class CatalogTestCase extends MysqlTestCase
{
    protected MysqlTrophyFixture $fixture;

    protected FakePictureServer $pictureServer;

    protected TemporaryImageDirectory $images;

    /** @var list<string> */
    protected array $pictureProblems = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->pictureServer = new FakePictureServer();
        $this->images = new TemporaryImageDirectory();
        $this->pictureProblems = [];
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->images->delete();
    }

    protected function createUpdater(PDO $database): CatalogUpdater
    {
        return new CatalogUpdater($database, new CatalogUpdatePlanner(new TitlePictures(
            new ImageDownloader($this->pictureServer),
            new PsnImageResolver(new PsnImageRegistry($database), $this->images->open()),
            function (string $message): void {
                $this->pictureProblems[] = $message;
            }
        )));
    }

    /**
     * Saves a title, and forgets what that left behind.
     */
    protected function save(PsnTitleFixture $sony): void
    {
        $this->createUpdater($this->database)->update($sony->read());
        $this->pictureServer->takeUrls();
        $this->clearTraces();
    }

    protected function clearTraces(): void
    {
        $this->database->exec('DELETE FROM log');
        $this->database->exec('DELETE FROM psn100_change');
    }

    /**
     * @return list<string>
     */
    protected function changelog(): array
    {
        return array_column($this->rows('SELECT change_type FROM psn100_change ORDER BY id'), 0);
    }

    /**
     * @return list<string>
     */
    protected function log(): array
    {
        return array_column($this->rows('SELECT message FROM log ORDER BY id'), 0);
    }

    /**
     * @return list<list<int|string|null>>
     */
    protected function rows(string $sql): array
    {
        return $this->database->query($sql)->fetchAll(PDO::FETCH_NUM);
    }
}
