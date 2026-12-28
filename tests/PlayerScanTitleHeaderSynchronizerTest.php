<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanTitleHeaderSynchronizer;
use PSN100\Cron\VerifiedTrophyTitle;
use PSN100\ImageHashCalculator;
use PSN100\TrophyCatalogSynchronizer;
use PSN100\TrophyImageDirectories;
use PSN100\TrophyImageDownloader;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/ImageHashCalculatorTest.php';

final class PlayerScanTitleHeaderSynchronizerTest extends TestCase
{
    private PDO $database;
    private string $titleIconDirectory;
    private PlayerScanTitleHeaderSynchronizer $synchronizer;

    protected function setUp(): void
    {
        $this->database = new PlayerScanTitleHeaderSynchronizerTestPDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            'CREATE TABLE trophy_title (
                np_communication_id TEXT PRIMARY KEY,
                name TEXT,
                detail TEXT,
                icon_url TEXT,
                platform TEXT,
                set_version TEXT
            )'
        );
        $this->database->exec(
            'CREATE TABLE trophy_title_meta (
                np_communication_id TEXT PRIMARY KEY,
                message TEXT NOT NULL
            )'
        );

        $this->titleIconDirectory = sys_get_temp_dir() . '/psn100-title-header-sync-' . uniqid('', true) . '/';
        mkdir($this->titleIconDirectory, 0777, true);

        $imageDownloader = new TrophyImageDownloader(
            new ImageHashCalculator(new FakeImageProcessor(supported: false)),
            null,
            static fn (string $url): ?string => $url === 'https://example.test/icon.png' ? 'icon-bytes' : null,
        );

        $this->synchronizer = new PlayerScanTitleHeaderSynchronizer(
            $this->database,
            new TrophyCatalogSynchronizer($this->database),
            new TrophyImageDirectories($this->titleIconDirectory, '/tmp/group', '/tmp/trophy', '/tmp/reward'),
            $imageDownloader,
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->titleIconDirectory);
    }

    public function testSyncInsertsTrophyTitleMetaRowWhenTitleAlreadyExists(): void
    {
        file_put_contents($this->titleIconDirectory . 'existing.png', 'icon-bytes');
        $this->database->exec(
            "INSERT INTO trophy_title (np_communication_id, name, detail, icon_url, platform, set_version)
            VALUES ('NPWR12345_00', 'Example Game', 'Details', 'existing.png', 'PS5', '01.00')"
        );

        $result = $this->synchronizer->sync($this->title('NPWR12345_00'));

        $this->assertFalse($result->titleDataChanged);
        $this->assertFalse($result->titleNeedsUpdate);
        $this->assertFalse($result->isNewTitle);

        $query = $this->database->prepare(
            'SELECT message FROM trophy_title_meta WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', 'NPWR12345_00', PDO::PARAM_STR);
        $query->execute();

        $this->assertSame('', $query->fetchColumn());
    }

    public function testSyncSkipsTitleUpdateWhenIncomingSetVersionIsOlder(): void
    {
        file_put_contents($this->titleIconDirectory . 'existing.png', 'icon-bytes');
        $this->database->exec(
            "INSERT INTO trophy_title (np_communication_id, name, detail, icon_url, platform, set_version)
            VALUES ('NPWR12345_00', 'Example Game', 'Stored detail', 'existing.png', 'PS5', '02.00')"
        );

        $result = $this->synchronizer->sync($this->title(
            'NPWR12345_00',
            detail: 'Incoming detail',
            setVersion: '01.00',
        ));

        $this->assertFalse($result->titleDataChanged);
        $this->assertFalse($result->titleNeedsUpdate);
        $this->assertFalse($result->isNewTitle);

        $query = $this->database->prepare(
            'SELECT detail, set_version FROM trophy_title WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', 'NPWR12345_00', PDO::PARAM_STR);
        $query->execute();
        $row = $query->fetch(PDO::FETCH_ASSOC);

        $this->assertSame('Stored detail', $row['detail']);
        $this->assertSame('02.00', $row['set_version']);
    }

    public function testSyncFormatsArchivePrefixWhenInsertingTitle(): void
    {
        $result = $this->synchronizer->sync($this->title(
            'NPWR12345_00',
            name: 'Arcade Archives Ace Driver',
        ));

        $this->assertTrue($result->titleDataChanged);
        $this->assertTrue($result->titleNeedsUpdate);
        $this->assertTrue($result->isNewTitle);

        $query = $this->database->prepare(
            'SELECT name FROM trophy_title WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', 'NPWR12345_00', PDO::PARAM_STR);
        $query->execute();

        $this->assertSame('Arcade Archives: Ace Driver', $query->fetchColumn());
    }

    public function testSyncRetainsFormattedArchivePrefixDuringNormalUpdate(): void
    {
        file_put_contents($this->titleIconDirectory . 'existing.png', 'icon-bytes');
        $this->database->exec(
            "INSERT INTO trophy_title (np_communication_id, name, detail, icon_url, platform, set_version)
            VALUES ('NPWR12345_00', 'Console Archives: Cool Boarders', 'Old details', 'existing.png', 'PS5', '01.00')"
        );

        $result = $this->synchronizer->sync($this->title(
            'NPWR12345_00',
            detail: 'Updated details',
            name: 'Console Archives Cool Boarders',
        ));

        $this->assertTrue($result->titleDataChanged);
        $this->assertTrue($result->titleNeedsUpdate);

        $query = $this->database->query(
            "SELECT name FROM trophy_title WHERE np_communication_id = 'NPWR12345_00'"
        );
        $this->assertSame('Console Archives: Cool Boarders', $query->fetchColumn());
    }

    public function testSyncDoesNotOverwriteIntentionalTitleRename(): void
    {
        file_put_contents($this->titleIconDirectory . 'existing.png', 'icon-bytes');
        $this->database->exec(
            "INSERT INTO trophy_title (np_communication_id, name, detail, icon_url, platform, set_version)
            VALUES ('NPWR12345_00', 'Dig Dug (Arcade Archives)', 'Details', 'existing.png', 'PS5', '01.00')"
        );

        $result = $this->synchronizer->sync($this->title(
            'NPWR12345_00',
            name: 'Arcade Archives Dig Dug',
        ));

        $this->assertFalse($result->titleDataChanged);

        $query = $this->database->prepare(
            'SELECT name FROM trophy_title WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', 'NPWR12345_00', PDO::PARAM_STR);
        $query->execute();

        $this->assertSame('Dig Dug (Arcade Archives)', $query->fetchColumn());
    }

    private function title(
        string $npCommunicationId,
        string $detail = 'Details',
        string $setVersion = '01.00',
        string $name = 'Example Game',
    ): VerifiedTrophyTitle {
        return new VerifiedTrophyTitle(
            $npCommunicationId,
            $name,
            $detail,
            'https://example.test/icon.png',
            $setVersion,
            ['PS5'],
        );
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = scandir($directory);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path . '/');
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}

final class PlayerScanTitleHeaderSynchronizerTestPDO extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'INSERT INTO trophy_title(')) {
            $query = 'INSERT INTO trophy_title (
                    np_communication_id, name, detail, icon_url, platform, set_version
                ) VALUES (
                    :np_communication_id, :name, :detail, :icon_url, :platform, :set_version
                ) ON CONFLICT (np_communication_id) DO UPDATE SET
                    detail = CASE
                        WHEN :incoming_version_is_older = 1 THEN trophy_title.detail
                        ELSE excluded.detail
                    END,
                    icon_url = excluded.icon_url,
                    set_version = excluded.set_version';
        }

        return parent::prepare(
            str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query),
            $options,
        );
    }
}
