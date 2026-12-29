<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanStaleGameDeletionService;
use PSN100\TrophyCalculator;
use PSN100\TrophyMergeEarnedCopier;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerScanStaleGameDeletionServiceTest extends TestCase
{
    private const string GAME = 'NPWR00001_00';
    private const string OTHER_GAME = 'NPWR00002_00';
    private const string MERGED_GAME = 'MERGE_000001';
    private const string PLAYER = '7';
    private const string OTHER_PLAYER = '8';

    private PDO $database;

    private PlayerScanStaleGameDeletionService $service;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            'CREATE TABLE trophy_title_player (account_id TEXT NOT NULL, np_communication_id TEXT NOT NULL)'
        );
        $this->database->exec("INSERT INTO trophy_title_player VALUES
            ('1', 'NPWR1'), ('1', 'NPWR2'), ('1', 'MERGE_1'), ('2', 'NPWR3')");

        $this->service = new PlayerScanStaleGameDeletionService($this->database);
    }

    public function testFindsOnlyThisPlayersPsnGamesThatWereNotListed(): void
    {
        $this->assertSame(['NPWR2'], $this->service->findMissingGames('1', ['NPWR1', 'NPWR9']));
        $this->assertSame([], $this->service->findMissingGames('1', ['NPWR1', 'NPWR2']));
    }

    public function testNoGamesAreMissingWhenSonyReturnsNoGames(): void
    {
        $this->assertSame([], $this->service->findMissingGames('1', []));
    }

    public function testSuppressesDeletionWhenScanDidNotCompleteCleanlyAndDeltaIsLarge(): void
    {
        $this->assertTrue($this->service->shouldSuppressDeletionForIncompleteScan(-50, false));
        $this->assertFalse($this->service->shouldSuppressDeletionForIncompleteScan(-49, false));
    }

    public function testDoesNotSuppressDeletionWhenScanCompletedCleanly(): void
    {
        $this->assertFalse($this->service->shouldSuppressDeletionForIncompleteScan(-50, true));
    }

    public function testRetriesWhenSonyReturnsNoGamesButLocalGamesExist(): void
    {
        $this->assertTrue($this->service->shouldRetryWhenSonyReturnsNoGames(0, 5));
        $this->assertFalse($this->service->shouldRetryWhenSonyReturnsNoGames(3, 5));
        $this->assertFalse($this->service->shouldRetryWhenSonyReturnsNoGames(0, 0));
    }

    public function testDeletesTheGameWithItsTrophiesOnlyForThisPlayer(): void
    {
        $fixture = $this->createFixture();
        if ($fixture === null) {
            return;
        }

        $this->play($fixture, self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02T00:00:00Z');
        $this->play($fixture, self::GAME, self::OTHER_PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02T00:00:00Z');
        $this->play($fixture, self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02T00:00:00Z');

        (new PlayerScanStaleGameDeletionService($fixture->database))->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame([], $fixture->fetchTrophies(self::GAME, self::PLAYER));
        $this->assertSame(null, $fixture->fetchTitlePlayer(self::GAME, self::PLAYER));
        $this->assertCount(1, $fixture->fetchTrophies(self::GAME, self::OTHER_PLAYER));
        $this->assertTrue($fixture->fetchTitlePlayer(self::GAME, self::OTHER_PLAYER) !== null);
        $this->assertCount(1, $fixture->fetchTrophies(self::OTHER_GAME, self::PLAYER));
    }

    public function testMergedGameOnlyKeepsWhatTheRemainingGamesGive(): void
    {
        $fixture = $this->createFixture();
        if ($fixture === null) {
            return;
        }

        $this->play($fixture, self::GAME, self::PLAYER, [
            0 => '2020-01-01 00:00:00',
            1 => '2020-02-02 00:00:00',
        ], '2024-01-01T00:00:00Z');
        $this->play($fixture, self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02T00:00:00Z');
        $fixture->execute(
            'INSERT INTO trophy_earned (trophy_id, account_id, progress, earned) VALUES (?, ?, 40, 0), (?, ?, 40, 0)',
            [
                $fixture->trophyId(self::OTHER_GAME, 2),
                self::PLAYER,
                $fixture->trophyId(self::MERGED_GAME, 2),
                self::PLAYER,
            ]
        );
        $this->assertSame(
            [0 => ['2020-01-01 00:00:00', null, 1], 1 => ['2020-02-02 00:00:00', null, 1], 2 => [null, 40, 0]],
            $fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );

        (new PlayerScanStaleGameDeletionService($fixture->database))->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame(
            [1 => ['2021-01-01 00:00:00', null, 1], 2 => [null, 40, 0]],
            $fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );
        $this->assertSame(
            [1, 0, 0, 0, 25, '2021-01-02 00:00:00', '2021-01-01 00:00:00', '2021-01-01 00:00:00'],
            $fixture->fetchTitlePlayer(self::MERGED_GAME, self::PLAYER)
        );
        $this->assertCount(2, $fixture->fetchTrophies(self::OTHER_GAME, self::PLAYER));
    }

    public function testMergedGameGetsNothingFromAGameThePlayerHasNoRowFor(): void
    {
        $fixture = $this->createFixture();
        if ($fixture === null) {
            return;
        }

        $fixture->addTitle('NPWR00003_00', ['default' => ['bronze', 'bronze', 'bronze', 'bronze']]);
        $fixture->addMerge('NPWR00003_00', self::MERGED_GAME);
        $fixture->earn('NPWR00003_00', self::PLAYER, [3 => '2019-01-01 00:00:00']);
        $this->play($fixture, self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02T00:00:00Z');
        $this->play($fixture, self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02T00:00:00Z');

        (new PlayerScanStaleGameDeletionService($fixture->database))->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame(
            [1 => ['2021-01-01 00:00:00', null, 1]],
            $fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );
    }

    public function testMergedGameGoesWithTheLastOfItsGames(): void
    {
        $fixture = $this->createFixture();
        if ($fixture === null) {
            return;
        }

        $this->play($fixture, self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02T00:00:00Z');
        $this->play($fixture, self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02T00:00:00Z');
        $this->play($fixture, self::GAME, self::OTHER_PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02T00:00:00Z');

        (new PlayerScanStaleGameDeletionService($fixture->database))
            ->deleteGames(self::PLAYER, [self::GAME, self::OTHER_GAME]);

        $this->assertSame([], $fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER));
        $this->assertSame(null, $fixture->fetchTitlePlayer(self::MERGED_GAME, self::PLAYER));
        $this->assertCount(1, $fixture->fetchTrophies(self::MERGED_GAME, self::OTHER_PLAYER));
        $this->assertTrue($fixture->fetchTitlePlayer(self::MERGED_GAME, self::OTHER_PLAYER) !== null);
    }

    public function testAnInterruptedDeletionIsFinishedByTheNextScan(): void
    {
        $fixture = $this->createFixture();
        if ($fixture === null) {
            return;
        }

        $this->play($fixture, self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02T00:00:00Z');
        $this->play($fixture, self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02T00:00:00Z');
        $service = new PlayerScanStaleGameDeletionService($fixture->database);

        foreach ([self::GAME, self::MERGED_GAME] as $lockedGame) {
            $otherConnection = MysqlTestDatabase::openSecondConnection();
            $otherConnection->beginTransaction();
            $lock = $otherConnection->prepare('SELECT * FROM trophy_earned WHERE trophy_id = ? FOR UPDATE');
            $lock->execute([$fixture->trophyId($lockedGame, 0)]);
            $fixture->execute('SET SESSION innodb_lock_wait_timeout = 1');

            $exception = null;
            try {
                $service->deleteGames(self::PLAYER, [self::GAME]);
            } catch (PDOException $exception) {
            }
            $otherConnection->rollBack();

            $this->assertTrue($exception !== null);
            $this->assertSame([self::GAME], $service->findMissingGames(self::PLAYER, [self::OTHER_GAME]));
        }

        $service->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame([], $service->findMissingGames(self::PLAYER, [self::OTHER_GAME]));
        $this->assertSame([], $fixture->fetchTrophies(self::GAME, self::PLAYER));
        $this->assertSame(
            [1 => ['2021-01-01 00:00:00', null, 1]],
            $fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );
    }

    /**
     * Two games with the same four trophies, merged into a third.
     */
    private function createFixture(): ?MysqlTrophyFixture
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return null;
        }

        $fixture = new MysqlTrophyFixture($database);
        foreach ([self::GAME, self::OTHER_GAME, self::MERGED_GAME] as $game) {
            $fixture->addTitle($game, ['default' => ['bronze', 'bronze', 'bronze', 'bronze']]);
        }
        $fixture->addMerge(self::GAME, self::MERGED_GAME);
        $fixture->addMerge(self::OTHER_GAME, self::MERGED_GAME);

        return $fixture;
    }

    /**
     * @param array<int, string> $earnedDates by order id
     */
    private function play(
        MysqlTrophyFixture $fixture,
        string $game,
        string $accountId,
        array $earnedDates,
        string $lastUpdatedDateTime,
    ): void {
        $fixture->earn($game, $accountId, $earnedDates);
        (new TrophyMergeEarnedCopier($fixture->database))->copyMergedTrophies($game);
        (new TrophyCalculator($fixture->database))->recalculateScannedTitle($game, $accountId, $lastUpdatedDateTime);
    }
}
