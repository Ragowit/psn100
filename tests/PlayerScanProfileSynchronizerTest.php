<?php

declare(strict_types=1);

use GuzzleHttp\Exception\TransferException;
use PSN100\Cron\PlayerScanProfileSyncResult;
use PSN100\Cron\PlayerScanProfileSynchronizer;
use PSN100\Cron\WorkerScanCoordinator;
use Tustin\Haste\Exception\NotFoundHttpException;
use Tustin\PlayStation\Client;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/PsnClientStubs.php';

final class PlayerScanProfileSynchronizerTest extends TestCase
{
    private PlayerScanProfileSynchronizer $synchronizer;

    private PDO $database;

    /** @var list<int> */
    private array $sleptSeconds = [];

    protected function setUp(): void
    {
        $database = new Pdo\Sqlite('sqlite::memory:');
        $database->createFunction('NOW', static fn (): string => '2026-01-10 12:00:00', 0);
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec('CREATE TABLE log (message TEXT NOT NULL)');
        $database->exec('CREATE TABLE setting (id INTEGER PRIMARY KEY, scanning TEXT, scan_progress TEXT)');
        $database->exec('CREATE TABLE player_queue (online_id TEXT PRIMARY KEY)');
        $database->exec(
            'CREATE TABLE player (
                account_id TEXT PRIMARY KEY,
                online_id TEXT NOT NULL,
                country TEXT,
                status INTEGER NOT NULL DEFAULT 99,
                last_updated_date TEXT,
                private_since TEXT
            )'
        );

        $this->database = $database;
        $this->sleptSeconds = [];

        $this->synchronizer = new PlayerScanProfileSynchronizer(
            $database,
            new WorkerScanCoordinator($database),
            sleeper: function (int $seconds): void {
                $this->sleptSeconds[] = $seconds;
            },
        );
    }

    public function testKeepsQueueEntryWhenPsnCannotBeReached(): void
    {
        $result = $this->synchronizeWithFailingLookup(new TransferException('cURL error 28: Operation timed out'));

        $this->assertTrue($result->shouldSkipPlayer());
        $this->assertSame([60], $this->sleptSeconds);
        $this->assertSame('1', (string) $this->database->query('SELECT COUNT(*) FROM player_queue')->fetchColumn());
    }

    public function testRemovesQueueEntryWhenPsnRefusesTheLookup(): void
    {
        $result = $this->synchronizeWithFailingLookup(new RuntimeException('Forbidden', 403));

        $this->assertTrue($result->shouldSkipPlayer());
        $this->assertSame([], $this->sleptSeconds);
        $this->assertSame('0', (string) $this->database->query('SELECT COUNT(*) FROM player_queue')->fetchColumn());
    }

    public function testMissingAccountIsMarkedWhenItIsStillStoredUnderAnOldName(): void
    {
        $this->database->exec("INSERT INTO player (account_id, online_id, status) VALUES ('100', 'OldName', 0)");
        $client = new Client();
        $client->onGet = static fn (): array => ['profile' => ['accountId' => '100', 'onlineId' => 'NewName']];
        $client->onFindUser = static fn (): object => throw new NotFoundHttpException('Not found');

        $this->synchronizer->synchronizeProfile($client, ['online_id' => 'NewName'], 1, 'NewName');

        $this->assertSame(
            [5, '2026-01-10 12:00:00'],
            $this->database->query('SELECT status, private_since FROM player')->fetch(PDO::FETCH_NUM)
        );
        // Checked daily for months, so it must not fill the log.
        $this->assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM log')->fetchColumn());
    }

    public function testMissingAccountDoesNotAffectAnotherPlayerStoredUnderTheSameName(): void
    {
        $this->database->exec(
            "INSERT INTO player (account_id, online_id, status) VALUES ('100', 'ReusedName', 0)"
        );
        $client = new Client();
        $client->onGet = static fn (): array => ['profile' => ['accountId' => '200', 'onlineId' => 'ReusedName']];
        $client->onFindUser = static fn (): object => throw new NotFoundHttpException('Not found');

        $this->synchronizer->synchronizeProfile($client, ['online_id' => 'ReusedName'], 1, 'ReusedName');

        $this->assertSame(
            ['100', 0, null, '2026-01-10 12:00:00'],
            $this->database
                ->query('SELECT account_id, status, private_since, last_updated_date FROM player')
                ->fetch(PDO::FETCH_NUM)
        );
    }

    private function synchronizeWithFailingLookup(Exception $failure): PlayerScanProfileSyncResult
    {
        $this->database->exec("INSERT INTO player_queue (online_id) VALUES ('player')");
        $client = new Client();
        $client->onGet = static function () use ($failure): never {
            throw $failure;
        };

        return $this->synchronizer->synchronizeProfile(
            $client,
            ['online_id' => 'player', 'account_id' => '100'],
            1,
            'player'
        );
    }

    public function testDetermineResolvedOnlineIdPrefersCurrentOnlineId(): void
    {
        $profile = [
            'currentOnlineId' => 'NewName',
            'onlineId' => 'OldName',
        ];

        $result = $this->synchronizer->determineResolvedOnlineId($profile, 'FallbackName');

        $this->assertSame('NewName', $result);
    }

    public function testDetermineResolvedOnlineIdFallsBackToOnlineId(): void
    {
        $profile = [
            'onlineId' => 'StoredName',
        ];

        $result = $this->synchronizer->determineResolvedOnlineId($profile, 'FallbackName');

        $this->assertSame('StoredName', $result);
    }

    public function testDetermineResolvedOnlineIdUsesFallbackWhenProfileIdsMissing(): void
    {
        $result = $this->synchronizer->determineResolvedOnlineId([], 'FallbackName');

        $this->assertSame('FallbackName', $result);
    }

    public function testNormalizeAccountIdValueRejectsNonNumericValues(): void
    {
        $this->assertSame(null, $this->synchronizer->normalizeAccountIdValue(''));
        $this->assertSame(null, $this->synchronizer->normalizeAccountIdValue('abc'));
        $this->assertSame(null, $this->synchronizer->normalizeAccountIdValue(null));
    }

    public function testSyncResultHelpers(): void
    {
        $success = PlayerScanProfileSyncResult::success(['online_id' => 'player'], new stdClass(), 'us');
        $skip = PlayerScanProfileSyncResult::skipPlayer();

        $this->assertTrue($success->isSuccess());
        $this->assertFalse($success->shouldSkipPlayer());
        $this->assertFalse($skip->isSuccess());
        $this->assertTrue($skip->shouldSkipPlayer());
    }

    public function testNormalizeAccountIdValueAcceptsIntegersAndDigitStrings(): void
    {
        $this->assertSame('12345', $this->synchronizer->normalizeAccountIdValue(12345));
        $this->assertSame('12345', $this->synchronizer->normalizeAccountIdValue(' 12345 '));
    }
}
