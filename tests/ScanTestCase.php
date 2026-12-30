<?php

declare(strict_types=1);

use PSN100\Cron\CodeChangeWatcher;
use PSN100\Cron\ThirtyMinuteCronJob;
use PSN100\Image\ImageDownloader;

require_once __DIR__ . '/CatalogTestCase.php';
require_once __DIR__ . '/FakeSony.php';

/**
 * Whole scans by worker 1. Only Sony, the waits and the pictures are not real. Worker 2 has nothing to do, so it is
 * the one that verifies the catalog.
 */
abstract class ScanTestCase extends CatalogTestCase
{
    /** The player that most tests are about. */
    protected const string ACCOUNT_ID = '7';
    protected const string ONLINE_ID = 'Hunter';

    protected const string GAME = 'NPWR10000_00';

    protected FakeSony $sony;

    protected ThirtyMinuteCronJob $job;

    /** @var list<int> */
    private array $waits = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->exec(
            "INSERT INTO setting (id, refresh_token, npsso, scanning) VALUES
                (1, 'refresh-1', '', '1'),
                (2, 'refresh-2', '', '2')"
        );
        $this->sony = new FakeSony();
        $this->waits = [];
        $this->job = $this->createJob($this->database);
    }

    protected function createJob(PDO $database, ?CodeChangeWatcher $codeChangeWatcher = null): ThirtyMinuteCronJob
    {
        return new ThirtyMinuteCronJob(
            $database,
            1,
            function (int $seconds): void {
                $this->waits[] = $seconds;
            },
            fn (): FakeSony => $this->sony,
            new ImageDownloader($this->pictureServer),
            $this->images->open(),
            $codeChangeWatcher ?? new CodeChangeWatcher([__FILE__]),
        );
    }

    /**
     * Adds the player to Sony, with one game that they have earned a trophy in.
     */
    protected function addPlayerWithGame(): FakeSonyPlayer
    {
        $player = $this->sony->addPlayer(self::ACCOUNT_ID, self::ONLINE_ID);
        $player->play($this->sony->addTitle(self::GAME), '2026-03-01T10:00:00Z', ['2026-03-01T09:00:00Z']);

        return $player;
    }

    /**
     * Has the player scanned, and forgets what that left behind.
     */
    protected function scanAndForget(string $onlineId = self::ONLINE_ID): void
    {
        $this->scan($onlineId);
        $this->assertSame([], $this->queue(), "The scan of {$onlineId} was not finished.");
        $this->clearTraces();
        $this->sony->takeRequests();
        $this->pictureServer->takeUrls();
        $this->takeWaits();
    }

    /**
     * Has the player scanned as soon as possible.
     */
    protected function scan(string $onlineId = self::ONLINE_ID): void
    {
        $this->enqueue($onlineId);
        $this->job->scanNextPlayer();
    }

    protected function enqueue(string $onlineId): void
    {
        $this->fixture->execute('INSERT IGNORE INTO player_queue (online_id, ip_address) VALUES (?, ?)', [$onlineId, '']);
    }

    /**
     * @return list<string>
     */
    protected function queue(): array
    {
        return array_column($this->rows('SELECT online_id FROM player_queue ORDER BY online_id'), 0);
    }

    /**
     * @return list<int> the seconds that the job has waited since the last time
     */
    protected function takeWaits(): array
    {
        $waits = $this->waits;
        $this->waits = [];

        return $waits;
    }

    /**
     * @return list<int|string|null>|null the columns of the player's row
     */
    protected function player(string $columns, string $accountId = self::ACCOUNT_ID): ?array
    {
        return $this->rows("SELECT {$columns} FROM player WHERE account_id = {$accountId}")[0] ?? null;
    }

    /**
     * @return array{string, string|null} whom worker 1 is scanning, and what the worker page tells about it
     */
    protected function worker(): array
    {
        return $this->rows("SELECT scanning, scan_progress ->> '$.title' FROM setting WHERE id = 1")[0];
    }

    /**
     * Moves the database's clock.
     */
    protected function setTime(string $time): void
    {
        $this->database->exec("SET timestamp = UNIX_TIMESTAMP('{$time}')");
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->database->exec('SET timestamp = DEFAULT');
        parent::tearDown();
    }
}
