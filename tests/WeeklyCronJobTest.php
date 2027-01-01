<?php

declare(strict_types=1);

use PSN100\Cron\WeeklyCronJob;

require_once __DIR__ . '/CronJobTestCase.php';

final class WeeklyCronJobTest extends CronJobTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->addRankedPlayers(4);
        $this->database->exec(
            'UPDATE player_ranking SET ranking_country = 11, rarity_ranking = 12, rarity_ranking_country = 13,
                in_game_rarity_ranking = 14, in_game_rarity_ranking_country = 15'
        );
        $this->database->exec(
            'UPDATE player SET rank_last_week = 9, rank_country_last_week = 9, rarity_rank_last_week = 9,
                rarity_rank_country_last_week = 9, in_game_rarity_rank_last_week = 9,
                in_game_rarity_rank_country_last_week = 9'
        );
    }

    public function testTheRanksAreRememberedForThosePlayersWhoHaveOne(): void
    {
        // The ranks of a player who was flagged a minute ago are still there. A new player has none yet.
        $this->database->exec('UPDATE player SET status = 1 WHERE account_id = 2');
        $this->database->exec('DELETE FROM player_ranking WHERE account_id = 3');

        new WeeklyCronJob($this->jobDatabase, $this->neverWait())->run();

        $this->assertSame(
            [[1, 1, 11, 12, 13, 14, 15], [2, 0, 0, 0, 0, 0, 0], [3, 0, 0, 0, 0, 0, 0], [4, 4, 11, 12, 13, 14, 15]],
            $this->fetchRanks()
        );
    }

    public function testSavingStartsOverWhenAPlayerIsBeingScanned(): void
    {
        $sleeper = $this->standInTheWay(
            fn (): int|false => $this->database->exec('UPDATE player SET points = 1 WHERE account_id = 4')
        );

        new WeeklyCronJob($this->jobDatabase, $sleeper)->run();

        $this->assertSame([3], $this->pauses);
        $this->assertStringContainsString(
            'Weekly job (saving the ranks) failed, retrying in 3 s: SQLSTATE[HY000]: General error: 1205',
            implode("\n", $this->fetchLog())
        );
        $this->assertSame([4, 4, 11, 12, 13, 14, 15], array_last($this->fetchRanks()));
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchRanks(): array
    {
        return $this->fetchRows(
            'SELECT account_id, rank_last_week, rank_country_last_week, rarity_rank_last_week,
                rarity_rank_country_last_week, in_game_rarity_rank_last_week, in_game_rarity_rank_country_last_week
            FROM player ORDER BY account_id'
        );
    }
}
