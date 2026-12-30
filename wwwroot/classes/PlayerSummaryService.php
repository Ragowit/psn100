<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class PlayerSummaryService
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Null for the players whose numbers the pages don't show.
     */
    #[\NoDiscard]
    public function getSummary(Player $player): ?PlayerSummary
    {
        if ($player->status->isRestricted()) {
            return null;
        }

        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $unearned = TrophyTotalsSql::UNEARNED;

        $query = $this->database->prepare(
            <<<SQL
            SELECT
                COUNT(*) AS games,
                SUM(ttp.progress = 100) AS completed_games,
                ROUND(AVG(ttp.progress), 2) AS average_progress,
                SUM({$unearned}) AS unearned_trophies
            FROM
                trophy_title_player ttp
                INNER JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
                INNER JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE
                ttm.status = {$normalGameStatus}
                AND ttp.account_id = :account_id
            SQL
        );
        $query->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);
        $query->execute();

        /** @var array<string, int|float|string|null> $row there is always one, with nulls when the player has no games */
        $row = $query->fetch(PDO::FETCH_ASSOC);

        return new PlayerSummary(
            (int) $row['games'],
            (int) $row['completed_games'],
            (float) $row['average_progress'],
            (int) $row['unearned_trophies']
        );
    }
}
