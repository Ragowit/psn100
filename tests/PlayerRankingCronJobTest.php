<?php

declare(strict_types=1);

use PSN100\Cron\PlayerRankingCronJob;

require_once __DIR__ . '/CronJobTestCase.php';

final class PlayerRankingCronJobTest extends CronJobTestCase
{
    /** Country, points, platinum, gold, silver, rarity points, in-game rarity points and status by account id. */
    private const array PLAYERS = [
        1 => ['se', 100, 1, 0, 0, 10, 5, 0],
        2 => ['se', 100, 1, 0, 0, 20, 5, 0],
        3 => ['us', 100, 0, 9, 8, 30, 0, 0],
        4 => ['us', 200, 0, 0, 0, 0, 9, 0],
        5 => ['us', 100, 0, 9, 9, 30, 0, 0],
        6 => ['us', 100, 0, 8, 99, 30, 0, 0],
        7 => ['no', 900, 99, 99, 99, 99, 99, 1],
        8 => ['no', 900, 99, 99, 99, 99, 99, 4],
    ];

    /** The ranks among everyone and in the country, for trophies, rarity and in-game rarity. */
    private const array RANKS = [
        [1, 2, 1, 5, 2, 2, 1],
        [2, 2, 1, 4, 1, 2, 1],
        [3, 5, 3, 1, 1, 4, 2],
        [4, 1, 1, 6, 4, 1, 1],
        [5, 4, 2, 1, 1, 4, 2],
        [6, 6, 4, 1, 1, 4, 2],
    ];

    private const array TOTALS = [['se', 2], ['us', 4]];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PLAYERS as $accountId => $player) {
            $this->fixture->execute(
                "INSERT INTO player (account_id, online_id, country, points, platinum, gold, silver, rarity_points,
                    in_game_rarity_points, status, plus, about_me)
                VALUES (?, CONCAT('player-', ?), ?, ?, ?, ?, ?, ?, ?, ?, 0, '')",
                [$accountId, $accountId, ...$player]
            );
        }
    }

    public function testPlayersAreRankedAgainstEveryoneAndAgainstTheirCountry(): void
    {
        $this->runJob();

        $this->assertSame(self::RANKS, $this->fetchRanks());
        $this->assertSame(self::TOTALS, $this->fetchTotals());
    }

    public function testRanksFollowThePlayers(): void
    {
        $this->runJob();
        $this->database->exec('UPDATE player SET status = 1 WHERE account_id = 4');
        $this->database->exec('UPDATE player SET status = 0 WHERE account_id = 8');
        $this->database->exec("UPDATE player SET country = 'us' WHERE account_id IN (1, 2)");

        $this->runJob();

        $this->assertSame(
            [
                [1, 2, 1, 6, 5, 2, 1],
                [2, 2, 1, 5, 4, 2, 1],
                [3, 5, 4, 2, 1, 4, 3],
                [5, 4, 3, 2, 1, 4, 3],
                [6, 6, 5, 2, 1, 4, 3],
                [8, 1, 1, 1, 1, 1, 1],
            ],
            $this->fetchRanks()
        );
        $this->assertSame([['no', 1], ['us', 5]], $this->fetchTotals());
    }

    public function testEveryKindOfRankIsCorrected(): void
    {
        $this->runJob();

        foreach (array_keys($this->database->query('SELECT * FROM player_ranking LIMIT 1')->fetch()) as $column) {
            if ($column !== 'account_id') {
                $this->database->exec("UPDATE player_ranking SET {$column} = 99 WHERE account_id = 3");
                $this->runJob();

                $this->assertSame(self::RANKS, $this->fetchRanks(), $column);
            }
        }
    }

    public function testOnlyTheRanksThatHaveChangedAreSaved(): void
    {
        $this->runJob();
        $updatesWithoutAChange = $this->countUpdates($this->runJob(...));
        $this->database->exec('UPDATE player SET in_game_rarity_points = 1 WHERE account_id = 6');

        $updates = $this->countUpdates($this->runJob(...));

        // The player shared the fourth place with two others, and now they share the fifth.
        $this->assertSame([5, 3], array_slice($this->fetchRanks()[2], 5));
        $this->assertSame([5, 3], array_slice($this->fetchRanks()[4], 5));
        $this->assertSame(2, $updates - $updatesWithoutAChange);
    }

    public function testTheLeaderboardsHaveTheOldRanksUntilEverythingIsSaved(): void
    {
        $this->runJob();
        $this->database->exec("UPDATE player SET points = 300, country = 'fi' WHERE account_id = 6");
        $seen = null;
        $this->jobDatabase->interruptBefore('INSERT INTO player_ranking_total', function () use (&$seen): void {
            $seen = [$this->fetchRanks(), $this->fetchTotals()];
        });

        $this->runJob();

        $this->assertSame([self::RANKS, self::TOTALS], $seen);
        $this->assertSame([6, 1, 1, 1, 1, 4, 1], array_last($this->fetchRanks()));
        $this->assertSame([['fi', 1], ['se', 2], ['us', 3]], $this->fetchTotals());
    }

    public function testTheJobWaitsNeitherForAScanNorForTheBackup(): void
    {
        $backup = MysqlTestDatabase::openSecondConnection();
        $backup->exec('LOCK INSTANCE FOR BACKUP');
        $this->database->beginTransaction();
        $this->database->exec('UPDATE player SET points = points + 1000');

        try {
            $this->runJob();
        } finally {
            $backup->exec('UNLOCK INSTANCE');
        }

        $this->database->rollBack();
        $this->assertSame(self::RANKS, $this->fetchRanks());
    }

    public function testNothingIsSavedWhenSavingFailsHalfway(): void
    {
        $this->database->exec("INSERT INTO player_ranking_total (country, players) VALUES ('gb', 99)");
        $sleeper = $this->standInTheWay(
            fn (): int|false => $this->database->exec('UPDATE player_ranking_total SET players = 100')
        );
        $ranksAfterTheFailure = null;

        new PlayerRankingCronJob(
            $this->jobDatabase,
            function (int $seconds) use ($sleeper, &$ranksAfterTheFailure): void {
                $ranksAfterTheFailure = $this->fetchRanks();
                $sleeper($seconds);
            }
        )->run();

        $this->assertSame([[], [3]], [$ranksAfterTheFailure, $this->pauses]);
        $this->assertStringContainsString(
            'Ranking job (saving the ranks) failed, retrying in 3 s: SQLSTATE[HY000]: General error: 1205',
            implode("\n", $this->fetchLog())
        );
        $this->assertSame([self::RANKS, self::TOTALS], [$this->fetchRanks(), $this->fetchTotals()]);
    }

    private function runJob(): void
    {
        new PlayerRankingCronJob($this->jobDatabase, $this->neverWait())->run();
    }

    /**
     * How many rows the job's connection updates, those in MySQL's own temporary tables included.
     *
     * @param \Closure(): void $work
     */
    private function countUpdates(\Closure $work): int
    {
        $count = fn (): int => (int) $this->jobDatabase
            ->query("SHOW SESSION STATUS LIKE 'Handler_update'")
            ->fetchColumn(1);
        $before = $count();
        $work();

        return $count() - $before;
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchRanks(): array
    {
        return $this->fetchRows(
            'SELECT account_id, ranking, ranking_country, rarity_ranking, rarity_ranking_country,
                in_game_rarity_ranking, in_game_rarity_ranking_country
            FROM player_ranking ORDER BY account_id'
        );
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchTotals(): array
    {
        return $this->fetchRows('SELECT country, players FROM player_ranking_total ORDER BY country');
    }
}
