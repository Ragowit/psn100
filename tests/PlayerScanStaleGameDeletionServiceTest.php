<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanStaleGameDeletionService;
use PSN100\Merge\MergedTrophyCopier;
use PSN100\TrophyCalculator;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerScanStaleGameDeletionServiceTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00001_00';
    private const string OTHER_GAME = 'NPWR00002_00';
    private const string MERGED_GAME = 'MERGE_000001';
    private const string PLAYER = '7';
    private const string OTHER_PLAYER = '8';

    private MysqlTrophyFixture $fixture;

    private PlayerScanStaleGameDeletionService $service;

    /**
     * Two games with the same four trophies, merged into a third.
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        foreach ([self::GAME, self::OTHER_GAME, self::MERGED_GAME] as $game) {
            $this->fixture->addTitle($game, ['default' => ['bronze', 'bronze', 'bronze', 'bronze']]);
        }
        $this->fixture->addMerge(self::GAME, self::MERGED_GAME);
        $this->fixture->addMerge(self::OTHER_GAME, self::MERGED_GAME);

        $this->service = new PlayerScanStaleGameDeletionService($this->database);
    }

    public function testDeletesTheGameWithItsTrophiesOnlyForThisPlayer(): void
    {
        $this->play(self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02 00:00:00');
        $this->play(self::GAME, self::OTHER_PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02 00:00:00');
        $this->play(self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02 00:00:00');

        $this->service->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame([], $this->fixture->fetchTrophies(self::GAME, self::PLAYER));
        $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::GAME, self::PLAYER));
        $this->assertCount(1, $this->fixture->fetchTrophies(self::GAME, self::OTHER_PLAYER));
        $this->assertTrue($this->fixture->fetchTitlePlayer(self::GAME, self::OTHER_PLAYER) !== null);
        $this->assertCount(1, $this->fixture->fetchTrophies(self::OTHER_GAME, self::PLAYER));
    }

    public function testMergedGameOnlyKeepsWhatTheRemainingGamesGive(): void
    {
        $this->play(self::GAME, self::PLAYER, [
            0 => '2020-01-01 00:00:00',
            1 => '2020-02-02 00:00:00',
        ], '2024-01-01 00:00:00');
        $this->play(self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02 00:00:00');
        $this->fixture->execute(
            'INSERT INTO trophy_earned (trophy_id, account_id, progress, earned) VALUES (?, ?, 40, 0), (?, ?, 40, 0)',
            [
                $this->fixture->trophyId(self::OTHER_GAME, 2),
                self::PLAYER,
                $this->fixture->trophyId(self::MERGED_GAME, 2),
                self::PLAYER,
            ]
        );
        $this->assertSame(
            [0 => ['2020-01-01 00:00:00', null, 1], 1 => ['2020-02-02 00:00:00', null, 1], 2 => [null, 40, 0]],
            $this->fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );

        $this->service->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame(
            [1 => ['2021-01-01 00:00:00', null, 1], 2 => [null, 40, 0]],
            $this->fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );
        $this->assertSame(
            [1, 0, 0, 0, 25, '2021-01-02 00:00:00', '2021-01-01 00:00:00', '2021-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED_GAME, self::PLAYER)
        );
        $this->assertCount(2, $this->fixture->fetchTrophies(self::OTHER_GAME, self::PLAYER));
    }

    public function testMergedGameGetsNothingFromAGameThePlayerHasNoRowFor(): void
    {
        $this->fixture->addTitle('NPWR00003_00', ['default' => ['bronze', 'bronze', 'bronze', 'bronze']]);
        $this->fixture->addMerge('NPWR00003_00', self::MERGED_GAME);
        $this->fixture->earn('NPWR00003_00', self::PLAYER, [3 => '2019-01-01 00:00:00']);
        $this->play(self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02 00:00:00');
        $this->play(self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02 00:00:00');

        $this->service->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame(
            [1 => ['2021-01-01 00:00:00', null, 1]],
            $this->fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );
    }

    public function testMergedGameGoesWithTheLastOfItsGames(): void
    {
        $this->play(self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02 00:00:00');
        $this->play(self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02 00:00:00');
        $this->play(self::GAME, self::OTHER_PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02 00:00:00');

        $this->service->deleteGames(self::PLAYER, [self::GAME, self::OTHER_GAME]);

        $this->assertSame([], $this->fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER));
        $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::MERGED_GAME, self::PLAYER));
        $this->assertCount(1, $this->fixture->fetchTrophies(self::MERGED_GAME, self::OTHER_PLAYER));
        $this->assertTrue($this->fixture->fetchTitlePlayer(self::MERGED_GAME, self::OTHER_PLAYER) !== null);
    }

    public function testAnInterruptedDeletionIsFinishedByTheNextScan(): void
    {
        $this->play(self::GAME, self::PLAYER, [0 => '2020-01-01 00:00:00'], '2020-01-02 00:00:00');
        $this->play(self::OTHER_GAME, self::PLAYER, [1 => '2021-01-01 00:00:00'], '2021-01-02 00:00:00');

        foreach ([self::GAME, self::MERGED_GAME] as $lockedGame) {
            $otherConnection = MysqlTestDatabase::openSecondConnection();
            $otherConnection->beginTransaction();
            $lock = $otherConnection->prepare('SELECT * FROM trophy_earned WHERE trophy_id = ? FOR UPDATE');
            $lock->execute([$this->fixture->trophyId($lockedGame, 0)]);
            $this->fixture->execute('SET SESSION innodb_lock_wait_timeout = 1');

            $exception = null;
            try {
                $this->service->deleteGames(self::PLAYER, [self::GAME]);
            } catch (PDOException $exception) {
            }
            $otherConnection->rollBack();

            $this->assertTrue($exception !== null);
            // The row that makes the next scan see that the game is missing.
            $this->assertTrue($this->fixture->fetchTitlePlayer(self::GAME, self::PLAYER) !== null);
        }

        $this->service->deleteGames(self::PLAYER, [self::GAME]);

        $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::GAME, self::PLAYER));
        $this->assertSame([], $this->fixture->fetchTrophies(self::GAME, self::PLAYER));
        $this->assertSame(
            [1 => ['2021-01-01 00:00:00', null, 1]],
            $this->fixture->fetchTrophies(self::MERGED_GAME, self::PLAYER)
        );
    }

    /**
     * @param array<int, string> $earnedDates by order id
     */
    private function play(string $game, string $accountId, array $earnedDates, string $lastUpdatedDate): void
    {
        $this->fixture->earn($game, $accountId, $earnedDates);
        new MergedTrophyCopier($this->database)->copy($game, self::MERGED_GAME, range(0, 3));
        new TrophyCalculator($this->database)->recalculateScannedTitle($game, $accountId, $lastUpdatedDate);
    }
}
