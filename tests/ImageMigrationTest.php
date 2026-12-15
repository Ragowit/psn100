<?php

declare(strict_types=1);

use PSN100\Image\Migration\ImageMigrationCommand;
use PSN100\Image\PsnImageEncoding;
use PSN100\Image\PsnImageRegistry;
use PSN100\Image\PsnImageType;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/PsnImageResolverTest.php';
require_once __DIR__ . '/../wwwroot/classes/TrophyImageDirectories.php';
require_once __DIR__ . '/../wwwroot/classes/ImageProcessor.php';
require_once __DIR__ . '/../wwwroot/classes/ImageHashCalculator.php';

final class ImageMigrationTest extends TestCase
{
    private PDO $database;
    private string $root;
    private string $quarantine;
    /** @var list<string> */
    private array $output = [];
    private string $png;
    private string $jpeg;
    private string $other;
    private string $large;

    protected function setUp(): void
    {
        $this->output = [];
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec('PRAGMA foreign_keys = ON');
        PsnImageResolverTest::createRegistryTables($this->database);
        $this->createSchema();

        $this->root = sys_get_temp_dir() . '/psn100-image-migration-' . uniqid('', true) . '/';
        $this->quarantine = $this->root . 'quarantine/';
        foreach (['img/title', 'img/group', 'img/trophy', 'img/reward'] as $directory) {
            mkdir($this->root . $directory, 0777, true);
        }

        $calculator = new ImageHashCalculator();
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $pngContents = PsnImageTestArtwork::png($artwork);
        $jpegContents = PsnImageTestArtwork::jpeg($artwork, 80);
        $otherContents = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(240, 240, withBadge: true));
        $largeContents = PsnImageTestArtwork::png(PsnImageTestArtwork::icon(512, 512));

        $this->png = $calculator->calculate($pngContents) . '.png';
        $this->jpeg = $calculator->calculate($jpegContents) . '.png';
        $this->other = $calculator->calculate($otherContents) . '.png';
        $this->large = $calculator->calculate($largeContents) . '.png';

        foreach (
            [
            $this->png => $pngContents,
            $this->jpeg => $jpegContents,
            $this->other => $otherContents,
            $this->large => $largeContents,
            ] as $filename => $contents
        ) {
            file_put_contents($this->root . 'img/trophy/' . $filename, $contents);
            touch($this->root . 'img/trophy/' . $filename, time() - 7 * 86_400);
        }

        file_put_contents($this->root . 'img/title/' . $this->png, $pngContents);
        file_put_contents($this->root . 'img/title/' . $this->jpeg, $jpegContents);

        $this->database->prepare("INSERT INTO trophy_title (id, np_communication_id, detail, icon_url, set_version) VALUES (1, 'NPWR1', 'd', ?, '01.00')")->execute([$this->jpeg]);
        $this->database->prepare("INSERT INTO trophy_title_history (id, trophy_title_id, detail, icon_url, set_version, discovered_at) VALUES (10, 1, 'd', ?, '01.00', '2026-01-01 10:00:00')")->execute([$this->png]);
        $this->database->prepare("INSERT INTO trophy_title_history (id, trophy_title_id, detail, icon_url, set_version, discovered_at) VALUES (11, 1, 'd', ?, '01.00', '2026-02-01 10:00:00')")->execute([$this->jpeg]);
        $this->database->exec("INSERT INTO psn100_change (id, time, change_type, param_1) VALUES (100, '2026-01-01 10:00:01', 'GAME_HISTORY_SNAPSHOT', 1)");
        $this->database->exec("INSERT INTO psn100_change (id, time, change_type, param_1) VALUES (101, '2026-02-01 10:00:00', 'GAME_HISTORY_SNAPSHOT', 1)");
        $this->database->prepare("INSERT INTO trophy (id, np_communication_id, group_id, order_id, icon_url, reward_image_url) VALUES (1, 'NPWR1', 'default', 0, ?, NULL)")->execute([$this->jpeg]);
        $this->database->prepare("INSERT INTO trophy (id, np_communication_id, group_id, order_id, icon_url, reward_image_url) VALUES (2, 'NPWR1', 'default', 1, ?, NULL)")->execute([$this->other]);
        $this->database->prepare("INSERT INTO trophy (id, np_communication_id, group_id, order_id, icon_url, reward_image_url) VALUES (3, 'NPWR2', 'default', 0, ?, NULL)")->execute([$this->large]);
        $this->database->prepare("INSERT INTO trophy_history (title_history_id, group_id, order_id, icon_url) VALUES (10, 'default', 0, ?)")->execute([$this->png]);
        $this->database->prepare("INSERT INTO trophy_history (title_history_id, group_id, order_id, icon_url) VALUES (11, 'default', 0, ?)")->execute([$this->jpeg]);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testIndexAndClusterOnlyWriteTheWorkTable(): void
    {
        $this->run('index');
        $this->run('cluster');

        $rows = $this->database->query(
            "SELECT filename, canonical_filename FROM psn100_image_migration WHERE image_type = 'trophy' ORDER BY filename"
        )->fetchAll(PDO::FETCH_KEY_PAIR);

        $this->assertSame($this->png, $rows[$this->jpeg], 'JPEG variant merges into the PNG.');
        $this->assertSame($this->png, $rows[$this->png]);
        $this->assertSame($this->other, $rows[$this->other], 'A local edit stays a separate image.');
        $this->assertSame($this->large, $rows[$this->large], 'A different size stays a separate image.');
        $this->assertSame($this->jpeg, $this->fetchValue('SELECT icon_url FROM trophy WHERE id = 1'));
        $this->assertSame(0, (int) $this->fetchValue('SELECT COUNT(*) FROM psn100_image'));
    }

    public function testOnlyFilesUsedByTheSameItemAreCompared(): void
    {
        // The same artwork re-encoded, but used by another trophy only: not merged.
        $artwork = PsnImageTestArtwork::icon(240, 240);
        $contents = PsnImageTestArtwork::jpeg($artwork, 90);
        $filename = (new ImageHashCalculator())->calculate($contents) . '.png';
        file_put_contents($this->root . 'img/trophy/' . $filename, $contents);
        $this->database->prepare("INSERT INTO trophy (id, np_communication_id, group_id, order_id, icon_url, reward_image_url) VALUES (4, 'NPWR3', 'default', 0, ?, NULL)")->execute([$filename]);

        $this->run('index', '--type=trophy');
        $this->run('cluster', '--type=trophy');

        $this->assertSame($filename, $this->fetchValue("SELECT canonical_filename FROM psn100_image_migration WHERE filename = '{$filename}'"));
        $this->assertSame($this->png, $this->fetchValue("SELECT canonical_filename FROM psn100_image_migration WHERE filename = '{$this->jpeg}'"));
    }

    public function testIndexIsResumable(): void
    {
        $this->run('index', '--type=trophy', '--limit=2');
        $this->assertSame(2, (int) $this->fetchValue('SELECT COUNT(*) FROM psn100_image_migration'));

        $this->run('index', '--type=trophy');
        $this->assertSame(4, (int) $this->fetchValue('SELECT COUNT(*) FROM psn100_image_migration'));
    }

    public function testIndexShardsSplitTheWorkWithoutOverlap(): void
    {
        $this->run('index', '--type=trophy', '--shard=0/2');
        $this->run('index', '--type=trophy', '--shard=1/2');

        $this->assertSame(4, (int) $this->fetchValue('SELECT COUNT(*) FROM psn100_image_migration'));
    }

    public function testApplyDryRunChangesNothing(): void
    {
        $this->run('index');
        $this->run('cluster');
        $this->run('apply');

        $this->assertSame($this->jpeg, $this->fetchValue('SELECT icon_url FROM trophy WHERE id = 1'));
        $this->assertSame(0, (int) $this->fetchValue('SELECT COUNT(*) FROM psn100_image'));
        $this->assertStringContainsString('trophy.icon_url: would update 1 rows', implode("\n", $this->output));
        $this->assertStringContainsString('dry run', implode("\n", $this->output));
    }

    public function testApplyRepointsReferencesBacksUpAndFillsRegistry(): void
    {
        $this->run('index');
        $this->run('cluster');
        $this->run('apply', '--apply');

        $this->assertSame($this->png, $this->fetchValue('SELECT icon_url FROM trophy WHERE id = 1'));
        $this->assertSame($this->other, $this->fetchValue('SELECT icon_url FROM trophy WHERE id = 2'));
        $this->assertSame($this->png, $this->fetchValue('SELECT icon_url FROM trophy_history WHERE title_history_id = 11'));
        $this->assertSame($this->png, $this->fetchValue('SELECT icon_url FROM trophy_title WHERE id = 1'));
        $this->assertSame($this->png, $this->fetchValue('SELECT icon_url FROM trophy_title_history WHERE id = 11'));

        $this->assertSame($this->jpeg, $this->fetchValue('SELECT icon_url FROM psn100_image_migration_bak_trophy_icon_url WHERE id = 1'));
        $this->assertSame(1, (int) $this->fetchValue('SELECT COUNT(*) FROM psn100_image_migration_bak_trophy_icon_url'));

        $registry = new PsnImageRegistry($this->database);
        $jpegMd5 = substr($this->jpeg, 0, 32);
        $this->assertSame($this->png, $registry->findVariantFilename(PsnImageType::Trophy, $jpegMd5));
        $this->assertSame(PsnImageEncoding::Png, $registry->findImage(PsnImageType::Trophy, $this->png)['encoding'] ?? null);

        // Running apply again is harmless.
        $this->run('apply', '--apply');
        $this->assertSame($this->png, $this->fetchValue('SELECT icon_url FROM trophy WHERE id = 1'));
    }

    public function testApplyOverridesVariantMappingsCreatedBeforeTheMigration(): void
    {
        $registry = new PsnImageRegistry($this->database);
        $jpegMd5 = substr($this->jpeg, 0, 32);
        $registry->registerVariant(PsnImageType::Trophy, $jpegMd5, $this->jpeg);

        $this->run('index');
        $this->run('cluster');
        $this->run('apply', '--apply');

        $this->assertSame($this->png, $registry->findVariantFilename(PsnImageType::Trophy, $jpegMd5));
    }

    public function testPlaceholderFilenameIsLeftAlone(): void
    {
        file_put_contents($this->root . 'img/trophy/.png', 'placeholder');
        touch($this->root . 'img/trophy/.png', time() - 30 * 86_400);
        $this->database->exec("INSERT INTO trophy (id, np_communication_id, group_id, order_id, icon_url, reward_image_url) VALUES (9, 'NPWR3', 'default', 0, '.png', '.png')");

        $this->run('index');
        $this->run('cluster');
        $this->run('apply', '--apply');
        $this->run('quarantine', '--apply');

        $this->assertSame(0, (int) $this->fetchValue("SELECT COUNT(*) FROM psn100_image_migration WHERE filename = '.png'"));
        $this->assertSame('.png', $this->fetchValue('SELECT icon_url FROM trophy WHERE id = 9'));
        $this->assertSame('.png', $this->fetchValue('SELECT reward_image_url FROM trophy WHERE id = 9'));
        $this->assertTrue(is_file($this->root . 'img/trophy/.png'));
    }

    public function testApplyRefusesBeforeClustering(): void
    {
        $this->run('index', '--type=trophy');

        try {
            $this->run('apply', '--type=trophy');
            $this->fail('apply must require the cluster phase.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('cluster phase', $exception->getMessage());
        }
    }

    public function testQuarantineMovesOnlyUnreferencedOldFilesAndCanRestore(): void
    {
        $this->run('index');
        $this->run('cluster');
        $this->run('apply', '--apply');

        $recent = $this->root . 'img/trophy/recent-download.png';
        file_put_contents($recent, 'fresh');

        $this->run('quarantine', '--type=trophy');
        $this->assertTrue(is_file($this->root . 'img/trophy/' . $this->jpeg), 'Dry run moves nothing.');

        $this->run('quarantine', '--type=trophy', '--apply');
        $this->assertFalse(is_file($this->root . 'img/trophy/' . $this->jpeg));
        $this->assertTrue(is_file($this->quarantine . 'trophy/' . $this->jpeg));
        $this->assertTrue(is_file($this->root . 'img/trophy/' . $this->png));
        $this->assertTrue(is_file($this->root . 'img/trophy/' . $this->other));
        $this->assertTrue(is_file($recent), 'Files inside the grace period stay.');

        $this->run('restore-quarantine', '--apply');
        $this->assertTrue(is_file($this->root . 'img/trophy/' . $this->jpeg));
    }

    public function testPruneHistoryDeletesSnapshotsThatBecameIdentical(): void
    {
        $this->run('index');
        $this->run('cluster');
        $this->run('apply', '--apply');

        $this->run('prune-history');
        $this->assertSame(2, (int) $this->fetchValue('SELECT COUNT(*) FROM trophy_title_history'));

        $this->run('prune-history', '--apply');
        $this->assertSame(1, (int) $this->fetchValue('SELECT COUNT(*) FROM trophy_title_history'));
        $this->assertSame(10, (int) $this->fetchValue('SELECT id FROM trophy_title_history'));
        $this->assertSame(0, (int) $this->fetchValue('SELECT COUNT(*) FROM trophy_history WHERE title_history_id = 11'));
        $this->assertSame(100, (int) $this->fetchValue('SELECT id FROM psn100_change'));
    }

    public function testReportWritesSpotCheckPage(): void
    {
        $this->run('index');
        $this->run('cluster');
        $html = $this->root . 'report.html';
        $this->run('report', '--type=trophy', '--html=' . $html);

        $page = (string) file_get_contents($html);
        $this->assertStringContainsString('img/trophy/' . $this->jpeg, $page);
        $this->assertStringContainsString('variants=1', implode("\n", $this->output));
    }

    public function testRollbackSqlRestoresEveryColumnFromItsBackup(): void
    {
        $this->run('rollback-sql');
        $sql = implode("\n", $this->output);

        $this->assertStringContainsString('UPDATE trophy_history t JOIN psn100_image_migration_bak_trophy_history_icon_url b', $sql);
        $this->assertStringContainsString('UPDATE trophy t JOIN psn100_image_migration_bak_trophy_reward_image_url b', $sql);
    }

    private function run(string ...$arguments): void
    {
        $command = new ImageMigrationCommand($this->database, function (string $line): void {
            $this->output[] = $line;
        });

        ob_start();
        try {
            $exitCode = $command->run([
                ...$arguments,
                '--img-root=' . $this->root . 'img/',
                '--quarantine-dir=' . $this->quarantine,
            ]);
        } finally {
            $this->output[] = (string) ob_get_clean();
        }

        $this->assertSame(0, $exitCode);
    }

    private function fetchValue(string $sql): mixed
    {
        return $this->database->query($sql)->fetchColumn();
    }

    private function createSchema(): void
    {
        $this->database->exec('CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT, detail TEXT, icon_url TEXT, set_version TEXT)');
        $this->database->exec('CREATE TABLE trophy_title_history (id INTEGER PRIMARY KEY, trophy_title_id INTEGER, detail TEXT, icon_url TEXT, set_version TEXT, discovered_at TEXT)');
        $this->database->exec('CREATE TABLE trophy_group (id INTEGER PRIMARY KEY, np_communication_id TEXT, group_id TEXT, name TEXT, detail TEXT, icon_url TEXT)');
        $this->database->exec('CREATE TABLE trophy_group_history (title_history_id INTEGER REFERENCES trophy_title_history(id) ON DELETE CASCADE, group_id TEXT, name TEXT, detail TEXT, icon_url TEXT, PRIMARY KEY (title_history_id, group_id))');
        $this->database->exec('CREATE TABLE trophy (id INTEGER PRIMARY KEY, np_communication_id TEXT, group_id TEXT, order_id INTEGER, icon_url TEXT, reward_image_url TEXT)');
        $this->database->exec('CREATE TABLE trophy_history (title_history_id INTEGER REFERENCES trophy_title_history(id) ON DELETE CASCADE, group_id TEXT, order_id INTEGER, name TEXT, detail TEXT, icon_url TEXT, progress_target_value INTEGER, PRIMARY KEY (title_history_id, group_id, order_id))');
        $this->database->exec('CREATE TABLE psn100_change (id INTEGER PRIMARY KEY, time TEXT, change_type TEXT, param_1 INTEGER, param_2 INTEGER, extra TEXT)');
        $this->database->exec(
            "CREATE TABLE psn100_image_migration (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                image_type TEXT NOT NULL,
                filename TEXT NOT NULL,
                decoded INTEGER NOT NULL,
                width INTEGER NOT NULL DEFAULT 0,
                height INTEGER NOT NULL DEFAULT 0,
                dhash TEXT NOT NULL DEFAULT '',
                thumbnail TEXT NOT NULL DEFAULT '',
                encoding TEXT NOT NULL DEFAULT '',
                byte_size INTEGER NOT NULL DEFAULT 0,
                pixel_md5 TEXT NOT NULL DEFAULT '',
                cluster_root INTEGER DEFAULT NULL,
                canonical_filename TEXT DEFAULT NULL,
                comparison TEXT DEFAULT NULL,
                UNIQUE (image_type, filename)
            )"
        );
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}
