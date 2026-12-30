<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\Game;

final readonly class PlayerAdvisorService
{
    private const int PAGE_SIZE = 50;

    /**
     * A game at 100 % has no obtainable trophy left, so the queries skip its trophies instead of
     * reading every one of them. New trophies lower the progress of all owners (TrophyCalculator).
     */
    private const int COMPLETED_PROGRESS = 100;

    public function __construct(private PDO $database)
    {
    }

    /**
     * The list is empty for the players whose trophies the pages don't show.
     */
    #[\NoDiscard]
    public function createPaginator(Player $player, PlatformFilter $platforms, int $requestedPage): Paginator
    {
        $count = $player->status->isRestricted() ? 0 : $this->countTrophies($player, $platforms);

        return new Paginator($requestedPage, $count, self::PAGE_SIZE);
    }

    /**
     * The inner query picks the trophies of the page and only reads the columns of trophy_earned that
     * idx_te_account_trophy holds, where a player's rows lie next to each other. The hint is needed
     * because the primary key looks cheaper to the optimizer, but costs one random read per trophy.
     * The progress is not in that index, so it is only read for the trophies that are shown.
     *
     * @param RarityScale $rarityScale what tells how common a trophy is; the most common ones come first
     * @return list<PlayerTrophy>
     */
    public function getTrophies(
        Player $player,
        PlatformFilter $platforms,
        RarityScale $rarityScale,
        Paginator $paginator
    ): array {
        if ($paginator->getTotalCount() === 0) {
            return [];
        }

        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $obtainableStatus = TrophyMetaStatus::Obtainable->value;
        $completedProgress = self::COMPLETED_PROGRESS;
        $columns = Game::COLUMNS . ', ' . Trophy::COLUMNS;
        $rarityColumn = match ($rarityScale) {
            RarityScale::Rarity => 'rarity_percent',
            RarityScale::Difficulty => 'in_game_rarity_percent',
        };

        $sql = <<<SQL
            SELECT
                {$columns},
                started.progress
            FROM (
                SELECT /*+ JOIN_INDEX(te idx_te_account_trophy) */
                    t.id AS trophy_id,
                    tm.{$rarityColumn} AS rarity,
                    ttp.last_updated_date
                FROM trophy_title_player ttp
                JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
                JOIN trophy t ON t.np_communication_id = ttp.np_communication_id
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                LEFT JOIN trophy_earned te ON
                    te.trophy_id = t.id
                    AND te.account_id = :account_id
                    AND te.earned = 1
                WHERE ttp.account_id = :account_id
                    AND ttp.progress < {$completedProgress}
                    AND ttm.status = {$normalGameStatus}
                    AND tm.status = {$obtainableStatus}
                    AND te.trophy_id IS NULL
                    AND {$platforms->toSql()}
                ORDER BY rarity DESC, ttp.last_updated_date DESC, t.id
                LIMIT :offset, :limit
            ) advisable
            JOIN trophy t ON t.id = advisable.trophy_id
            JOIN trophy_meta tm ON tm.trophy_id = t.id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
            LEFT JOIN trophy_earned started ON
                started.trophy_id = t.id
                AND started.account_id = :account_id
            ORDER BY advisable.rarity DESC, advisable.last_updated_date DESC, advisable.trophy_id
        SQL;

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);
        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $query->execute();

        return array_map(PlayerTrophy::fromRow(...), array_values($query->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * Counts from the stored totals instead of the trophies: joining trophy_earned for every trophy of
     * every started game reads one random row per trophy, which took seconds for large accounts.
     */
    private function countTrophies(Player $player, PlatformFilter $platforms): int
    {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $completedProgress = self::COMPLETED_PROGRESS;
        $unearned = TrophyTotalsSql::UNEARNED;

        $query = $this->database->prepare(
            <<<SQL
            SELECT SUM({$unearned})
            FROM trophy_title_player ttp
            JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
            WHERE ttp.account_id = :account_id
                AND ttp.progress < {$completedProgress}
                AND ttm.status = {$normalGameStatus}
                AND {$platforms->toSql()}
            SQL
        );
        $query->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);
        $query->execute();

        return (int) $query->fetchColumn();
    }
}
