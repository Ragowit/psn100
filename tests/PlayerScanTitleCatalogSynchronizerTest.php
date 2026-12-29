<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanTitleCatalogSynchronizer;
use PSN100\Cron\PlayerScanTitleCatalogSyncResult;
use PSN100\ImageHashCalculator;
use PSN100\Psn100Logger;
use PSN100\TrophyImageDirectories;
use PSN100\TrophyImageDownloader;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/ImageHashCalculatorTest.php';
require_once __DIR__ . '/PlayerScanTitleHeaderSynchronizerTest.php';

final class PlayerScanTitleCatalogSynchronizerTest extends TestCase
{
    /** @var list<int> */
    private array $sleptSeconds = [];

    protected function setUp(): void
    {
        $this->sleptSeconds = [];
    }

    private function recordSleep(int $seconds): void
    {
        $this->sleptSeconds[] = $seconds;
    }

    public function testSynchronizeCatalogResultFactoryPreservesMergeParents(): void
    {
        $result = PlayerScanTitleCatalogSyncResult::synced(
            newTrophies: true,
            isNewTitle: true,
            titleId: 42,
            mergeParentsToRecompute: ['NPWR99999_00'],
        );

        $this->assertFalse($result->restartScan);
        $this->assertTrue($result->newTrophies);
        $this->assertTrue($result->isNewTitle);
        $this->assertSame(42, $result->titleId);
        $this->assertSame(['NPWR99999_00'], $result->mergeParentsToRecompute);
    }

    public function testSynchronizeCatalogRestartsBeforeWritingWhenWorkerPayloadsDiffer(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec('CREATE TABLE log (message TEXT NOT NULL)');
        $fetches = 0;
        $synchronizer = new PlayerScanTitleCatalogSynchronizer(
            $database,
            new Psn100Logger($database),
            trophyDataFetcher: static function () use (&$fetches): array {
                $fetches++;

                return ['trophies' => [['trophyId' => 1, 'trophyName' => $fetches % 2 === 1 ? 'Expected' : 'Wrong']]];
            },
            sleeper: $this->recordSleep(...),
        );

        $result = $synchronizer->synchronizeCatalog(
            new PlayerScanTitleCatalogTestTrophyTitle('NPWR12345_00'),
            new stdClass(),
            new stdClass(),
        );

        $this->assertTrue($result->restartScan);
        $this->assertSame(6, $fetches);
        $this->assertSame([5, 5], $this->sleptSeconds);
        $messages = $database->query('SELECT message FROM log')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('trophies.id 1.trophyName: "Expected" vs "Wrong"', $messages[0]);
    }

    public function testSynchronizeCatalogAcceptsGroupsAndTrophiesInAnotherOrder(): void
    {
        [$result, $messages] = $this->synchronizeWithVerification(static function (array $trophyData): array {
            $trophyData['trophyGroups'][0]['trophies'] = array_reverse($trophyData['trophyGroups'][0]['trophies']);
            $trophyData['trophyGroups'] = array_reverse($trophyData['trophyGroups']);

            return $trophyData;
        });

        // The incomplete title metadata stops the scan, but only after the payloads matched.
        $this->assertTrue($result->restartScan);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('did not include complete title metadata', $messages[0]);
        $this->assertSame([], $this->sleptSeconds);
    }

    public function testSynchronizeCatalogAsksBothWorkersAgainWhenOneAnswerDeviates(): void
    {
        [$result, $messages] = $this->synchronizeWithVerification(
            static function (array $trophyData): array {
                $trophyData['trophyGroups'][0]['trophyGroupIconUrl'] = 'https://example.test/other-icon.png';

                return $trophyData;
            },
            alteredAnswers: 1,
        );

        // As above: the payloads matched, now in the second attempt, and the mismatch is not logged.
        $this->assertTrue($result->restartScan);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('did not include complete title metadata', $messages[0]);
        $this->assertSame([5], $this->sleptSeconds);
    }

    public function testSynchronizeCatalogNamesTheGroupMissingFromOnePayload(): void
    {
        [$result, $messages] = $this->synchronizeWithVerification(static function (array $trophyData): array {
            array_shift($trophyData['trophyGroups']);

            return $trophyData;
        });

        $this->assertTrue($result->restartScan);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString(
            'Differences in the last of 3 attempts: trophyGroups.id default: {',
            $messages[0],
        );
        $this->assertStringContainsString('vs (missing)', $messages[0]);
        $this->assertFalse(str_contains($messages[0], 'id 001'));
    }

    /**
     * @param \Closure(array<string, mixed>): array<string, mixed> $alterVerification
     * @param int $alteredAnswers How many of the verification worker's answers are altered, from the first one.
     * @return array{PlayerScanTitleCatalogSyncResult, list<string>}
     */
    private function synchronizeWithVerification(\Closure $alterVerification, int $alteredAnswers = PHP_INT_MAX): array
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec('CREATE TABLE log (message TEXT NOT NULL)');
        $trophyData = ['trophyGroups' => [
            ['trophyGroupId' => 'default', 'trophies' => [['trophyId' => 0], ['trophyId' => 1]]],
            ['trophyGroupId' => '001', 'trophies' => [['trophyId' => 51]]],
        ]];
        $verificationWorker = new stdClass();
        $synchronizer = new PlayerScanTitleCatalogSynchronizer(
            $database,
            new Psn100Logger($database),
            trophyDataFetcher: static function (
                string $npCommunicationId,
                object $worker,
            ) use (
                $trophyData,
                $alterVerification,
                $verificationWorker,
                &$alteredAnswers,
            ): array {
                return $worker === $verificationWorker && $alteredAnswers-- > 0
                    ? $alterVerification($trophyData)
                    : $trophyData;
            },
            sleeper: $this->recordSleep(...),
        );

        $result = $synchronizer->synchronizeCatalog(
            new PlayerScanTitleCatalogTestTrophyTitle('NPWR12345_00'),
            new stdClass(),
            $verificationWorker,
        );

        return [$result, $database->query('SELECT message FROM log')->fetchAll(PDO::FETCH_COLUMN)];
    }

    public function testSynchronizeCatalogIgnoresAnotherGamesDataInPlayersTrophyList(): void
    {
        $directory = sys_get_temp_dir() . '/psn100-title-catalog-sync-' . uniqid('', true) . '/';
        mkdir($directory, 0777, true);
        file_put_contents($directory . 'icon.png', 'icon-bytes');

        try {
            $database = $this->createCatalogDatabase();
            $downloads = [];
            $downloader = new TrophyImageDownloader(
                new ImageHashCalculator(new FakeImageProcessor(supported: false)),
                null,
                static function (string $url) use (&$downloads): string {
                    $downloads[] = $url;

                    return 'other-icon-bytes';
                },
            );
            $synchronizer = new PlayerScanTitleCatalogSynchronizer(
                $database,
                new Psn100Logger($database),
                imageDirectories: new TrophyImageDirectories($directory, $directory, $directory, $directory),
                imageDownloader: $downloader,
                trophyDataFetcher: static fn (): array => self::orderTrophyData(),
            );

            $result = $synchronizer->synchronizeCatalog(
                new PlayerScanTitleCatalogTestTrophyTitle(
                    'NPWR06616_00',
                    name: "Cabela's Dangerous Hunts 2011",
                    detail: "Cabela's Dangerous Hunts 2011",
                    trophySetVersion: '01.02',
                ),
                new stdClass(),
                new stdClass(),
            );

            $this->assertFalse($result->restartScan);
            $this->assertSame([], $downloads);
            $this->assertSame(
                ['The Order: 1886 Trophy Set', 'icon.png', '01.00'],
                $database->query('SELECT detail, icon_url, set_version FROM trophy_title')->fetch(PDO::FETCH_NUM),
            );

            $messages = $database->query('SELECT message FROM log')->fetchAll(PDO::FETCH_COLUMN);
            $this->assertCount(1, $messages);
            $this->assertStringContainsString('setVersion: "01.00" vs "01.02"', $messages[0]);
        } finally {
            unlink($directory . 'icon.png');
            rmdir($directory);
        }
    }

    public function testSynchronizeCatalogRestartsWhenTitleMetadataIsIncomplete(): void
    {
        $database = $this->createCatalogDatabase();
        $synchronizer = new PlayerScanTitleCatalogSynchronizer(
            $database,
            new Psn100Logger($database),
            trophyDataFetcher: static function (): array {
                $trophyData = self::orderTrophyData();
                unset($trophyData['trophyTitle']['trophySetVersion']);

                return $trophyData;
            },
        );

        $result = $synchronizer->synchronizeCatalog(
            new PlayerScanTitleCatalogTestTrophyTitle('NPWR06616_00'),
            new stdClass(),
            new stdClass(),
        );

        $this->assertTrue($result->restartScan);
        $this->assertSame(1, (int) $database->query('SELECT COUNT(*) FROM log')->fetchColumn());
    }

    /**
     * @return array<string, mixed>
     */
    private static function orderTrophyData(): array
    {
        return [
            'trophyTitle' => [
                'trophySetVersion' => '01.00',
                'trophyTitleName' => 'The Order: 1886',
                'trophyTitleDetail' => 'The Order: 1886 Trophy Set',
                'trophyTitleIconUrl' => 'https://example.test/order.png',
                'trophyTitlePlatform' => 'PS4',
            ],
            'trophyGroups' => [[
                'trophyGroupId' => 'default',
                'trophyGroupName' => 'The Order: 1886',
                'trophyGroupDetail' => '',
                'trophyGroupIconUrl' => 'https://example.test/order.png',
                'trophies' => [[
                    'trophyId' => 0,
                    'trophyHidden' => false,
                    'trophyType' => 'platinum',
                    'trophyName' => 'Platinum',
                    'trophyDetail' => 'Earn all trophies',
                    'trophyIconUrl' => 'https://example.test/platinum.png',
                ]],
            ]],
        ];
    }

    private function createCatalogDatabase(): PDO
    {
        $database = new PlayerScanTitleHeaderSynchronizerTestPDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec(<<<'SQL'
            CREATE TABLE log (message TEXT NOT NULL);
            CREATE TABLE trophy_title (
                id INTEGER PRIMARY KEY, np_communication_id TEXT UNIQUE, name TEXT, detail TEXT, icon_url TEXT,
                platform TEXT, set_version TEXT
            );
            CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, message TEXT, status INTEGER);
            CREATE TABLE trophy_group (
                np_communication_id TEXT, group_id TEXT, name TEXT, detail TEXT, icon_url TEXT
            );
            CREATE TABLE trophy (
                id INTEGER PRIMARY KEY, np_communication_id TEXT, group_id TEXT, order_id INTEGER, hidden INTEGER,
                type TEXT, name TEXT, detail TEXT, icon_url TEXT, progress_target_value INTEGER, reward_name TEXT,
                reward_image_url TEXT
            );
            CREATE TABLE trophy_meta (
                trophy_id INTEGER PRIMARY KEY, rarity_percent REAL, rarity_point INTEGER, status INTEGER,
                owners INTEGER, rarity_name TEXT
            );
            INSERT INTO trophy_title VALUES (
                2223, 'NPWR06616_00', 'The Order: 1886', 'The Order: 1886 Trophy Set', 'icon.png', 'PS4', '01.00'
            );
            INSERT INTO trophy_group VALUES ('NPWR06616_00', 'default', 'The Order: 1886', '', 'icon.png');
            INSERT INTO trophy VALUES (
                1, 'NPWR06616_00', 'default', 0, 0, 'platinum', 'Platinum', 'Earn all trophies', 'icon.png', NULL,
                NULL, NULL
            );
            SQL);

        return $database;
    }
}

final class PlayerScanTitleCatalogTestTrophyTitle
{
    public function __construct(
        private readonly string $npCommunicationId,
        private readonly string $name = 'Example Game',
        private readonly string $detail = 'Details',
        private readonly string $trophySetVersion = '01.00',
    ) {
    }

    public function npCommunicationId(): string
    {
        return $this->npCommunicationId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function detail(): string
    {
        return $this->detail;
    }

    public function iconUrl(): string
    {
        return 'https://example.test/icon.png';
    }

    public function trophySetVersion(): string
    {
        return $this->trophySetVersion;
    }
}
