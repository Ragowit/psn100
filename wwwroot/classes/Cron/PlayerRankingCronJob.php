<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\DatabaseTransaction;
use PSN100\PlayerStatus;
use PSN100\Psn100Logger;

/**
 * Ranks the players against everyone, and against those from the same country.
 *
 * They are ranked in a table that only the job can see, and then just the ranks that have changed are saved. That
 * keeps the leaderboards readable all the time, also while a backup stops changes to the tables' structure.
 */
final readonly class PlayerRankingCronJob implements CronJobInterface
{
    private CronJobSteps $steps;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, \Closure $sleeper = sleep(...))
    {
        $this->steps = new CronJobSteps('Ranking job', new Psn100Logger($database), $sleeper);
    }

    #[\Override]
    public function run(): void
    {
        // The scans must not have to wait for what the job reads.
        $this->database->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        $this->steps->run('ranking the players', $this->rankPlayers(...));
        $this->steps->run(
            'saving the ranks',
            fn () => DatabaseTransaction::run($this->database, $this->saveRanks(...))
        );
    }

    private function rankPlayers(): void
    {
        $normalStatus = PlayerStatus::NORMAL->value;

        $this->database->exec('DROP TEMPORARY TABLE IF EXISTS tmp_player_ranking');
        $this->database->exec(
            <<<SQL
            CREATE TEMPORARY TABLE tmp_player_ranking (PRIMARY KEY (account_id))
            SELECT
                account_id,
                country,
                RANK() OVER (ORDER BY points DESC, platinum DESC, gold DESC, silver DESC) AS ranking,
                RANK() OVER (
                    PARTITION BY country ORDER BY points DESC, platinum DESC, gold DESC, silver DESC
                ) AS ranking_country,
                RANK() OVER (ORDER BY rarity_points DESC) AS rarity_ranking,
                RANK() OVER (PARTITION BY country ORDER BY rarity_points DESC) AS rarity_ranking_country,
                RANK() OVER (ORDER BY in_game_rarity_points DESC) AS in_game_rarity_ranking,
                RANK() OVER (
                    PARTITION BY country ORDER BY in_game_rarity_points DESC
                ) AS in_game_rarity_ranking_country
            FROM
                player
            WHERE
                status = {$normalStatus}
            SQL
        );
    }

    private function saveRanks(): void
    {
        $this->database->exec(
            <<<'SQL'
            DELETE FROM player_ranking
            WHERE NOT EXISTS (
                SELECT 1 FROM tmp_player_ranking n WHERE n.account_id = player_ranking.account_id
            )
            SQL
        );
        $this->database->exec(
            <<<'SQL'
            REPLACE INTO player_ranking (
                account_id,
                ranking,
                ranking_country,
                rarity_ranking,
                rarity_ranking_country,
                in_game_rarity_ranking,
                in_game_rarity_ranking_country
            )
            SELECT
                n.account_id,
                n.ranking,
                n.ranking_country,
                n.rarity_ranking,
                n.rarity_ranking_country,
                n.in_game_rarity_ranking,
                n.in_game_rarity_ranking_country
            FROM
                tmp_player_ranking n
                LEFT JOIN player_ranking r ON r.account_id = n.account_id
            WHERE
                r.account_id IS NULL
                OR r.ranking <> n.ranking
                OR r.ranking_country <> n.ranking_country
                OR r.rarity_ranking <> n.rarity_ranking
                OR r.rarity_ranking_country <> n.rarity_ranking_country
                OR r.in_game_rarity_ranking <> n.in_game_rarity_ranking
                OR r.in_game_rarity_ranking_country <> n.in_game_rarity_ranking_country
            SQL
        );

        // So that the pages don't have to count the players every time.
        $this->database->exec('DELETE FROM player_ranking_total');
        $this->database->exec(
            'INSERT INTO player_ranking_total (country, players)
            SELECT country, COUNT(*) FROM tmp_player_ranking GROUP BY country'
        );
    }
}
