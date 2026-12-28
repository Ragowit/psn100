<?php

declare(strict_types=1);

use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\Cron\PlayerEarnedTrophyPersister;
use PSN100\Cron\PlayerScanCatalogSideEffects;
use PSN100\Cron\PlayerScanCompletionService;
use PSN100\Cron\PlayerScanStaleGameDeletionService;
use PSN100\Cron\PlayerScanTitleCatalogSynchronizer;
use PSN100\Cron\PlayerScanTitleMetadataHelper;
use PSN100\Cron\PlayerScanTrophyProgressSynchronizer;
use PSN100\Cron\PlayerScanTrophyTitleLoop;
use PSN100\Cron\PlayerScanTrophyTitleRefresher;
use PSN100\Cron\WorkerScanCoordinator;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use PSN100\TrophyHistoryRecorder;
use PSN100\TrophyMergeService;

require_once __DIR__ . '/TestCase.php';

final class PlayerScanTrophyTitleLoopTest extends TestCase
{
    private PDO $database;
    private PlayerScanTrophyTitleLoop $trophyTitleLoop;
    /** @var list<int> */
    private array $sleepCalls = [];

    protected function setUp(): void
    {
        $this->database = new PlayerScanTrophyTitleLoopTestDatabase('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec('CREATE TABLE log (message TEXT NOT NULL)');
        $this->database->exec('CREATE TABLE player_queue (online_id TEXT PRIMARY KEY)');
        $this->database->exec('CREATE TABLE player (account_id INTEGER PRIMARY KEY, online_id TEXT NOT NULL, last_updated_date TEXT)');
        $this->database->exec('CREATE TABLE setting (id INTEGER PRIMARY KEY, scanning TEXT, scan_progress TEXT)');
        $this->database->exec("INSERT INTO setting (id, scanning, scan_progress) VALUES (1, 'ExampleUser', NULL)");
        $this->database->exec('CREATE TABLE trophy_title_player (
            account_id TEXT NOT NULL,
            np_communication_id TEXT NOT NULL,
            last_updated_date TEXT,
            PRIMARY KEY (account_id, np_communication_id)
        )');

        $this->sleepCalls = [];
        $logger = new Psn100Logger($this->database);
        $titleMetadataHelper = new PlayerScanTitleMetadataHelper();
        $workerScanCoordinator = new WorkerScanCoordinator($this->database);
        $trophyCalculator = new TrophyCalculator($this->database);
        $historyRecorder = new TrophyHistoryRecorder($this->database, $logger);
        $automaticTrophyTitleMergeService = new AutomaticTrophyTitleMergeService(
            $this->database,
            new TrophyMergeService($this->database)
        );
        $earnedTrophyPersister = new PlayerEarnedTrophyPersister($this->database, $titleMetadataHelper);

        $this->trophyTitleLoop = new PlayerScanTrophyTitleLoop(
            $this->database,
            $logger,
            $workerScanCoordinator,
            $titleMetadataHelper,
            new PlayerScanTitleCatalogSynchronizer(
                $this->database,
                $logger,
                catalogSideEffects: new PlayerScanCatalogSideEffects(
                    $this->database,
                    $historyRecorder,
                    $automaticTrophyTitleMergeService,
                ),
            ),
            new PlayerScanTrophyProgressSynchronizer(
                $this->database,
                $trophyCalculator,
                $logger,
                $earnedTrophyPersister,
                $automaticTrophyTitleMergeService,
            ),
            new PlayerScanStaleGameDeletionService($this->database),
            new PlayerScanCompletionService($this->database),
            new PlayerScanTrophyTitleRefresher($logger, $titleMetadataHelper, $workerScanCoordinator),
            function (int $seconds): void {
                $this->sleepCalls[] = $seconds;
            },
        );
    }

    public function testDetermineScanStartIndexRescansWhenInvalidTimestampsDiffer(): void
    {
        $trophyTitles = [
            new PlayerScanTrophyTitleLoopTestTrophyTitle('NPWR12345_00', 'not-a-valid-date'),
        ];

        $gameLastUpdatedDate = [
            'NPWR12345_00' => 'also-not-valid',
        ];

        $result = $this->trophyTitleLoop->determineScanStartIndex($trophyTitles, $gameLastUpdatedDate);

        $this->assertSame(0, $result);
    }

    public function testCatalogVerificationRestartBacksOffBeforeRetrying(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/PlayerScanTrophyTitleLoop.php');

        $this->assertStringContainsString('Trophy catalog verification failed. Waiting 1 minute before retrying.', $source);
        $this->assertStringContainsString('($this->sleeper)(60);', $source);
    }

    public function testDetermineScanStartIndexRescansWhenInvalidTimestampsMatch(): void
    {
        $invalidTimestamp = 'not-a-valid-date';
        $trophyTitles = [
            new PlayerScanTrophyTitleLoopTestTrophyTitle('NPWR12345_00', $invalidTimestamp),
        ];

        $gameLastUpdatedDate = [
            'NPWR12345_00' => $invalidTimestamp,
        ];

        $result = $this->trophyTitleLoop->determineScanStartIndex($trophyTitles, $gameLastUpdatedDate);

        $this->assertSame(0, $result);
    }

    public function testHandleInvalidTitleLastUpdatedDateResponseDefersPlayerScan(): void
    {
        $this->database->exec("INSERT INTO player_queue (online_id) VALUES ('ExampleUser')");

        $reflection = new ReflectionMethod(PlayerScanTrophyTitleLoop::class, 'handleInvalidTitleLastUpdatedDateResponse');
        $reflection->invoke(
            $this->trophyTitleLoop,
            ['online_id' => 'ExampleUser'],
            1,
            'NPWR12345_00'
        );

        $queueCount = $this->database->query('SELECT COUNT(*) FROM player_queue')->fetchColumn();
        $this->assertSame(0, (int) $queueCount);

        $setting = $this->database->query('SELECT scanning, scan_progress FROM setting WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        $this->assertTrue(is_array($setting));
        $this->assertSame('1', (string) $setting['scanning']);
        $this->assertSame(null, $setting['scan_progress']);

        $logMessage = $this->database->query('SELECT message FROM log ORDER BY rowid DESC LIMIT 1')->fetchColumn();
        $this->assertStringContainsString('NPWR12345_00', (string) $logMessage);
    }

    public function testProcessAccessibleTrophyTitlesRetriesTransientFetchExceptions(): void
    {
        $recheck = 'ExampleUser';
        $missingTrophyTitleRetry = ['ExampleUser' => true];
        $trophyTitleCountRetry = ['ExampleUser' => true];
        $invalidTitleDateRetry = ['ExampleUser:NPWR12345_00' => true, 'OtherUser:NPWR99999_00' => true];

        $result = $this->trophyTitleLoop->processAccessibleTrophyTitles(
            new stdClass(),
            static fn (): object => new stdClass(),
            new PlayerScanTrophyTitleLoopTestUserThatThrowsOnTrophyTitles(
                new RuntimeException('cURL error 18: transfer closed with outstanding read data remaining')
            ),
            ['online_id' => 'ExampleUser'],
            ['id' => 1],
            'ExampleUser',
            $recheck,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );

        $this->assertTrue($result->shouldContinueLoop());
        $this->assertSame([5], $this->sleepCalls);
        $this->assertSame('', $recheck);
        $this->assertSame([], $missingTrophyTitleRetry);
        $this->assertSame([], $trophyTitleCountRetry);
        $this->assertSame(['OtherUser:NPWR99999_00' => true], $invalidTitleDateRetry);

        $scanProgress = $this->database->query('SELECT scan_progress FROM setting WHERE id = 1')->fetchColumn();
        $this->assertTrue(is_string($scanProgress));
        $this->assertStringContainsString('fetching game list', $scanProgress);

        $logCount = (int) $this->database->query('SELECT COUNT(*) FROM log')->fetchColumn();
        $this->assertSame(0, $logCount);
    }

    public function testProcessAccessibleTrophyTitlesRetriesTypeErrorsQuickly(): void
    {
        $recheck = 'ExampleUser';
        $missingTrophyTitleRetry = ['ExampleUser' => true];
        $trophyTitleCountRetry = ['ExampleUser' => true];
        $invalidTitleDateRetry = ['ExampleUser:NPWR12345_00' => true];

        $result = $this->trophyTitleLoop->processAccessibleTrophyTitles(
            new stdClass(),
            static fn (): object => new stdClass(),
            new PlayerScanTrophyTitleLoopTestUserThatThrowsOnTrophyTitles(
                new TypeError('Unexpected trophyTitles payload')
            ),
            ['online_id' => 'ExampleUser'],
            ['id' => 1],
            'ExampleUser',
            $recheck,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );

        $this->assertTrue($result->shouldContinueLoop());
        $this->assertSame([5], $this->sleepCalls);
        $this->assertSame('', $recheck);
        $this->assertSame([], $missingTrophyTitleRetry);
        $this->assertSame([], $trophyTitleCountRetry);
        $this->assertSame([], $invalidTitleDateRetry);
    }

    public function testMissingGameIconLogNamesBothPlayerAndGame(): void
    {
        $recheck = '';
        $missingTrophyTitleRetry = [];
        $trophyTitleCountRetry = [];
        $invalidTitleDateRetry = [];

        $result = $this->trophyTitleLoop->processAccessibleTrophyTitles(
            new stdClass(),
            static fn (): object => new stdClass(),
            new PlayerScanTrophyTitleLoopTestUserWithMissingGameIcon(),
            ['online_id' => 'ExampleUser'],
            ['id' => 1],
            'ExampleUser',
            $recheck,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );

        $this->assertTrue($result->shouldContinueLoop());

        $messages = $this->database->query('SELECT message FROM log ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(
            'Restarting scan of player ExampleUser: the PlayStation API returned no icon for game "Example Game" (NPWR12345_00).',
            $messages[array_key_last($messages)]
        );
    }

    public function testProcessAccessibleTrophyTitlesRetriesTrophySummaryTypeErrorAtStart(): void
    {
        $recheck = 'ExampleUser';
        $missingTrophyTitleRetry = ['ExampleUser' => true];
        $trophyTitleCountRetry = ['ExampleUser' => true];
        $invalidTitleDateRetry = ['ExampleUser:NPWR12345_00' => true];

        $result = $this->trophyTitleLoop->processAccessibleTrophyTitles(
            new stdClass(),
            static fn (): object => new stdClass(),
            new PlayerScanTrophyTitleLoopTestUserThatThrowsOnTrophySummary(
                new TypeError(
                    'PSN100\PlayStation\PsnPayload::__construct(): Argument #1 ($data) must be of type'
                    . ' array, null given'
                )
            ),
            ['online_id' => 'ExampleUser'],
            ['id' => 1],
            'ExampleUser',
            $recheck,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );

        $this->assertTrue($result->shouldContinueLoop());
        $this->assertSame([5], $this->sleepCalls);
        $this->assertSame('', $recheck);
        $this->assertSame([], $missingTrophyTitleRetry);
        $this->assertSame([], $trophyTitleCountRetry);
        $this->assertSame([], $invalidTitleDateRetry);

        $scanProgress = $this->database->query('SELECT scan_progress FROM setting WHERE id = 1')->fetchColumn();
        $this->assertTrue(is_string($scanProgress));
        $this->assertStringContainsString('trophy summary', $scanProgress);

        // Transient trophy-summary failures are no longer written to the error log.
        $logCount = $this->database->query('SELECT COUNT(*) FROM log')->fetchColumn();
        $this->assertSame(0, (int) $logCount);
    }

    public function testProcessAccessibleTrophyTitlesRetriesTrophySummaryTypeErrorAtEnd(): void
    {
        $this->database->exec(
            "INSERT INTO trophy_title_player (account_id, np_communication_id, last_updated_date)
             VALUES ('2498580493801829235', 'NPWR12345_00', '2024-01-01T00:00:00Z')"
        );

        $recheck = 'ExampleUser';
        $missingTrophyTitleRetry = [];
        $trophyTitleCountRetry = [];
        $invalidTitleDateRetry = [];

        $result = $this->trophyTitleLoop->processAccessibleTrophyTitles(
            new stdClass(),
            static function (): never {
                throw new RuntimeException('Verification worker should not be requested for an unchanged catalog.');
            },
            new PlayerScanTrophyTitleLoopTestUserThatThrowsOnEndTrophySummary(
                new TypeError(
                    'PSN100\PlayStation\PsnPayload::__construct(): Argument #1 ($data) must be of type'
                    . ' array, null given'
                )
            ),
            ['online_id' => 'ExampleUser'],
            ['id' => 1],
            'ExampleUser',
            $recheck,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );

        $this->assertTrue($result->shouldContinueLoop());
        $this->assertSame([5], $this->sleepCalls);
        $this->assertSame('', $recheck);

        // The following assertions are commented out because the logging behavior has been modified to not log transient failures as errors.
        // $logMessage = $this->database->query('SELECT message FROM log ORDER BY rowid DESC LIMIT 1')->fetchColumn();
        // $this->assertStringContainsString('Failed to fetch trophy summary', (string) $logMessage);
        // $this->assertStringContainsString('null given', (string) $logMessage);
    }

    public function testDeletesMissingGameInTheSameScanOnceConfirmed(): void
    {
        $this->createDeletionFixture();

        $this->scan(new PlayerScanTrophyTitleLoopTestUserWithGameLists([
            ['NPWR11111_00'], ['NPWR11111_00'], ['NPWR11111_00'], ['NPWR11111_00'],
        ]));

        $this->assertSame([15, 15, 15], $this->sleepCalls);
        $this->assertSame(['NPWR11111_00'], $this->localGames());
    }

    public function testKeepsMissingGameThatPsnListsAgain(): void
    {
        $this->createDeletionFixture();

        $this->scan(new PlayerScanTrophyTitleLoopTestUserWithGameLists([
            ['NPWR11111_00'], ['NPWR11111_00', 'NPWR22222_00'],
        ]));

        $this->assertSame([15], $this->sleepCalls);
        $this->assertSame(['NPWR11111_00', 'NPWR22222_00'], $this->localGames());
    }

    public function testKeepsMissingGameAndRescansWhenConfirmationFails(): void
    {
        $this->createDeletionFixture();

        $recheck = $this->scan(new PlayerScanTrophyTitleLoopTestUserWithGameLists([
            ['NPWR11111_00'], new RuntimeException('timeout'),
        ]));

        $this->assertSame([15, 5], $this->sleepCalls);
        $this->assertSame('', $recheck);
        $this->assertSame(['NPWR11111_00', 'NPWR22222_00'], $this->localGames());
    }

    public function testDoesNotWaitWhenNoGameIsMissing(): void
    {
        $this->createDeletionFixture();

        // Listed twice, so the counts differ although nothing is missing.
        $this->scan(new PlayerScanTrophyTitleLoopTestUserWithGameLists([
            ['NPWR11111_00', 'NPWR22222_00', 'NPWR22222_00'],
        ]));

        $this->assertSame([], $this->sleepCalls);
        $this->assertSame(['NPWR11111_00', 'NPWR22222_00'], $this->localGames());
    }

    private function createDeletionFixture(): void
    {
        foreach (['bronze', 'silver', 'gold', 'platinum'] as $column) {
            $this->database->exec("ALTER TABLE trophy_title_player ADD COLUMN {$column} INTEGER DEFAULT 0");
            $this->database->exec("ALTER TABLE player ADD COLUMN {$column} INTEGER DEFAULT 0");
        }
        foreach (['level', 'progress', 'points', 'trophy_count_npwr'] as $column) {
            $this->database->exec("ALTER TABLE player ADD COLUMN {$column} INTEGER DEFAULT 0");
        }
        $this->database->exec('CREATE TABLE trophy_title (np_communication_id TEXT)');
        $this->database->exec(
            'CREATE TABLE trophy_title_meta (np_communication_id TEXT, parent_np_communication_id TEXT, status INTEGER)'
        );
        $this->database->exec('CREATE TABLE trophy_group_player (account_id TEXT, np_communication_id TEXT)');
        $this->database->exec('CREATE TABLE trophy (id INTEGER, np_communication_id TEXT)');
        $this->database->exec('CREATE TABLE trophy_earned (account_id TEXT, trophy_id INTEGER)');
        $this->database->exec(
            "INSERT INTO player (account_id, online_id) VALUES (2498580493801829235, 'ExampleUser')"
        );
        $this->database->exec(
            "INSERT INTO trophy_title_player (account_id, np_communication_id, last_updated_date) VALUES
                ('2498580493801829235', 'NPWR11111_00', '2024-01-01T00:00:00Z'),
                ('2498580493801829235', 'NPWR22222_00', '2024-01-01T00:00:00Z')"
        );
    }

    private function scan(object $user): string
    {
        $recheck = 'ExampleUser';
        $missingTrophyTitleRetry = [];
        $trophyTitleCountRetry = [];
        $invalidTitleDateRetry = [];

        $result = $this->trophyTitleLoop->processAccessibleTrophyTitles(
            new stdClass(),
            static fn (): never => throw new RuntimeException('No different worker is available.'),
            $user,
            ['online_id' => 'ExampleUser'],
            ['id' => 1],
            'ExampleUser',
            $recheck,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );

        // The summary has a trophy that is not stored here, so a finished first pass asks for a second one.
        $this->assertTrue($result->shouldContinueLoop());

        return $recheck;
    }

    /** @return list<string> */
    private function localGames(): array
    {
        return $this->database->query('SELECT np_communication_id FROM trophy_title_player ORDER BY 1')
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}

/**
 * SQLite needs AS before the table alias in a DELETE, which MySQL accepts without.
 */
final class PlayerScanTrophyTitleLoopTestDatabase extends PDO
{
    #[\Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(
            (string) preg_replace('/^DELETE FROM (\w+) (tgp|ttp) /', 'DELETE FROM $1 AS $2 ', $query),
            $options
        );
    }
}

final class PlayerScanTrophyTitleLoopTestUserWithGameLists
{
    private int $calls = 0;

    /** @param list<list<string>|Throwable> $answers */
    public function __construct(private readonly array $answers)
    {
    }

    public function accountId(): string
    {
        return '2498580493801829235';
    }

    public function onlineId(): string
    {
        return 'ExampleUser';
    }

    public function trophySummary(): PlayerScanTrophyTitleLoopTestTrophySummary
    {
        return new PlayerScanTrophyTitleLoopTestTrophySummary(1);
    }

    public function trophyTitles(): PlayerScanTrophyTitleLoopTestTrophyTitleCollection
    {
        $answer = $this->answers[$this->calls++];
        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return new PlayerScanTrophyTitleLoopTestTrophyTitleCollection(array_map(
            static fn (string $game): object => new PlayerScanTrophyTitleLoopTestTrophyTitle(
                $game,
                '2024-01-01T00:00:00Z',
                'Example Game'
            ),
            $answer
        ));
    }
}

final class PlayerScanTrophyTitleLoopTestUserThatThrowsOnTrophyTitles
{
    public function __construct(private readonly Throwable $exception)
    {
    }

    public function accountId(): string
    {
        return '2498580493801829235';
    }

    public function trophySummary(): PlayerScanTrophyTitleLoopTestTrophySummary
    {
        return new PlayerScanTrophyTitleLoopTestTrophySummary();
    }

    public function trophyTitles(): never
    {
        throw $this->exception;
    }
}

final class PlayerScanTrophyTitleLoopTestUserThatThrowsOnTrophySummary
{
    public function __construct(private readonly Throwable $exception)
    {
    }

    public function accountId(): string
    {
        return '2498580493801829235';
    }

    public function trophySummary(): never
    {
        throw $this->exception;
    }

    public function trophyTitles(): never
    {
        throw new RuntimeException('trophyTitles should not be called when trophySummary fails first');
    }
}

final class PlayerScanTrophyTitleLoopTestUserWithMissingGameIcon
{
    public function accountId(): string
    {
        return '2498580493801829235';
    }

    public function trophySummary(): PlayerScanTrophyTitleLoopTestTrophySummary
    {
        return new PlayerScanTrophyTitleLoopTestTrophySummary();
    }

    public function trophyTitles(): PlayerScanTrophyTitleLoopTestTrophyTitleCollection
    {
        return new PlayerScanTrophyTitleLoopTestTrophyTitleCollection([
            new PlayerScanTrophyTitleLoopTestTrophyTitle(
                'NPWR12345_00',
                '2024-01-01T00:00:00Z',
                'Example Game',
                ''
            ),
        ]);
    }
}

final class PlayerScanTrophyTitleLoopTestUserThatThrowsOnEndTrophySummary
{
    private int $trophySummaryCalls = 0;

    public function __construct(private readonly Throwable $exception)
    {
    }

    public function accountId(): string
    {
        return '2498580493801829235';
    }

    public function trophySummary(): PlayerScanTrophyTitleLoopTestTrophySummary
    {
        $this->trophySummaryCalls++;

        if ($this->trophySummaryCalls > 1) {
            throw $this->exception;
        }

        return new PlayerScanTrophyTitleLoopTestTrophySummary();
    }

    public function trophyTitles(): PlayerScanTrophyTitleLoopTestTrophyTitleCollection
    {
        return new PlayerScanTrophyTitleLoopTestTrophyTitleCollection([
            new PlayerScanTrophyTitleLoopTestTrophyTitle(
                'NPWR12345_00',
                '2024-01-01T00:00:00Z',
                'Example Game'
            ),
        ]);
    }
}

final class PlayerScanTrophyTitleLoopTestTrophyTitleCollection implements IteratorAggregate
{
    /**
     * @param list<object> $titles
     */
    public function __construct(private readonly array $titles)
    {
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->titles);
    }
}

final class PlayerScanTrophyTitleLoopTestTrophySummary
{
    public function __construct(private readonly int $bronze = 0)
    {
    }

    public function platinum(): int
    {
        return 0;
    }

    public function gold(): int
    {
        return 0;
    }

    public function silver(): int
    {
        return 0;
    }

    public function bronze(): int
    {
        return $this->bronze;
    }
}

final class PlayerScanTrophyTitleLoopTestTrophyTitle
{
    public function __construct(
        private readonly string $npCommunicationId,
        private readonly string $lastUpdatedDateTime,
        private readonly string $name = '',
        private readonly string $iconUrl = 'https://example.test/icon.png',
    ) {
    }

    public function npCommunicationId(): string
    {
        return $this->npCommunicationId;
    }

    public function lastUpdatedDateTime(): string
    {
        return $this->lastUpdatedDateTime;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function iconUrl(): string
    {
        return $this->iconUrl;
    }
}
