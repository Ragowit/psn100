<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\DatabaseConnectionLoss;
use PSN100\PlayerStatus;
use Throwable;

final readonly class WeeklyCronJob implements CronJobInterface
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private const string UPDATE_PLAYER_RANKINGS_QUERY =
        <<<'SQL'
        UPDATE player p
        JOIN player_ranking r ON p.account_id = r.account_id
        SET
            p.rank_last_week = r.ranking,
            p.rarity_rank_last_week = r.rarity_ranking,
            p.in_game_rarity_rank_last_week = r.in_game_rarity_ranking,
            p.rank_country_last_week = r.ranking_country,
            p.rarity_rank_country_last_week = r.rarity_ranking_country,
            p.in_game_rarity_rank_country_last_week = r.in_game_rarity_ranking_country
        WHERE p.status = 
        SQL . PlayerStatus::NORMAL->value;

    private const string RESET_INACTIVE_RANKINGS_QUERY =
        <<<'SQL'
        UPDATE
            player p
        SET
            p.rank_last_week = 0,
            p.rank_country_last_week = 0,
            p.rarity_rank_last_week = 0,
            p.rarity_rank_country_last_week = 0,
            p.in_game_rarity_rank_last_week = 0,
            p.in_game_rarity_rank_country_last_week = 0
        WHERE
            p.status != 
        SQL . PlayerStatus::NORMAL->value;

    public function __construct(
        private PDO $database,
        private int $retryDelaySeconds = 3,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
    }

    #[\Override]
    public function run(): void
    {
        $this->executeWithRetry($this->updateLeaderboardsForActivePlayers(...));
        $this->executeWithRetry($this->resetRankingsForInactivePlayers(...));
    }

    private function updateLeaderboardsForActivePlayers(): void
    {
        $query = $this->database->prepare(self::UPDATE_PLAYER_RANKINGS_QUERY);
        $query->execute();
    }

    private function resetRankingsForInactivePlayers(): void
    {
        $query = $this->database->prepare(self::RESET_INACTIVE_RANKINGS_QUERY);
        $query->execute();
    }

    private function executeWithRetry(\Closure $operation): void
    {
        while (true) {
            try {
                $operation();

                return;
            } catch (Throwable $exception) {
                if (DatabaseConnectionLoss::isCause($exception)) {
                    // Retrying on a dead handle can never succeed; the bootstrapper reconnects and reruns the job.
                    throw $exception;
                }

                ($this->sleeper)($this->retryDelaySeconds);
            }
        }
    }
}
