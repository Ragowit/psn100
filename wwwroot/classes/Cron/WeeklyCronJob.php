<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayerStatus;
use PSN100\Psn100Logger;

/**
 * Remembers every player's ranks, so that the leaderboards can show how they have changed since last week.
 */
final readonly class WeeklyCronJob implements CronJobInterface
{
    private CronJobSteps $steps;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, \Closure $sleeper = sleep(...))
    {
        $this->steps = new CronJobSteps('Weekly job', new Psn100Logger($database), $sleeper);
    }

    #[\Override]
    public function run(): void
    {
        $this->steps->run('saving the ranks', $this->saveRanks(...));
    }

    private function saveRanks(): void
    {
        $normalStatus = PlayerStatus::NORMAL->value;

        // A rank of 0 is none at all.
        $this->database->exec(
            <<<SQL
            UPDATE
                player p
                LEFT JOIN player_ranking r ON r.account_id = p.account_id AND p.status = {$normalStatus}
            SET
                p.rank_last_week = IFNULL(r.ranking, 0),
                p.rank_country_last_week = IFNULL(r.ranking_country, 0),
                p.rarity_rank_last_week = IFNULL(r.rarity_ranking, 0),
                p.rarity_rank_country_last_week = IFNULL(r.rarity_ranking_country, 0),
                p.in_game_rarity_rank_last_week = IFNULL(r.in_game_rarity_ranking, 0),
                p.in_game_rarity_rank_country_last_week = IFNULL(r.in_game_rarity_ranking_country, 0)
            SQL
        );
    }
}
