<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class PlayerAdvisorService
{
    public const int PAGE_SIZE = 50;

    /**
     * A game at 100 % has no obtainable trophy left, so the queries skip its trophies instead of
     * reading every one of them. New trophies lower the progress of all owners (TrophyCalculator).
     */
    private const int COMPLETED_PROGRESS = 100;

    public function __construct(
        private PDO $database,
        private Utility $utility,
    ) {
    }

    /**
     * Counts from the stored totals instead of the trophies: joining trophy_earned for every trophy of
     * every started game reads one random row per trophy, which took seconds for large accounts.
     */
    public function countAdvisableTrophies(int $accountId, PlayerAdvisorFilter $filter): int
    {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $completedProgress = self::COMPLETED_PROGRESS;
        $unearned = TrophyTotalsSql::UNEARNED;

        $sql = <<<SQL
            SELECT COALESCE(SUM({$unearned}), 0)
            FROM trophy_title_player ttp
            JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
            WHERE ttp.account_id = :account_id
                AND ttp.progress < {$completedProgress}
                AND ttm.status = {$normalGameStatus}
        SQL;

        $sql .= $this->buildPlatformClause($filter);

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * The inner query picks the trophies of the page and only reads the columns of trophy_earned that
     * idx_te_account_trophy holds, where a player's rows lie next to each other. The hint is needed
     * because the primary key looks cheaper to the optimizer, but costs one random read per trophy.
     * The progress is not in that index, so it is only read for the trophies that are shown.
     *
     * @return PlayerAdvisableTrophy[]
     */
    public function getAdvisableTrophies(
        int $accountId,
        PlayerAdvisorFilter $filter,
        Paginator $paginator
    ): array {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $obtainableStatus = TrophyMetaStatus::Obtainable->value;
        $completedProgress = self::COMPLETED_PROGRESS;
        $rarityColumn = $this->resolveRarityColumn($filter);
        $platformClause = $this->buildPlatformClause($filter);

        $sql = <<<SQL
            SELECT
                t.id AS trophy_id,
                t.type AS trophy_type,
                t.name AS trophy_name,
                t.detail AS trophy_detail,
                t.icon_url AS trophy_icon,
                tm.rarity_percent,
                tm.in_game_rarity_percent,
                t.progress_target_value,
                t.reward_name,
                t.reward_image_url,
                tt.id AS game_id,
                tt.name AS game_name,
                tt.icon_url AS game_icon,
                tt.platform,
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
                    AND te.trophy_id IS NULL{$platformClause}
                ORDER BY rarity DESC, ttp.last_updated_date DESC, t.id
                LIMIT :offset, :limit
            ) advisable
            JOIN trophy t ON t.id = advisable.trophy_id
            JOIN trophy_meta tm ON tm.trophy_id = t.id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            LEFT JOIN trophy_earned started ON
                started.trophy_id = t.id
                AND started.account_id = :account_id
            ORDER BY advisable.rarity DESC, advisable.last_updated_date DESC, advisable.trophy_id
        SQL;

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $query->execute();

        $trophies = [];

        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $trophyData) {
            if (!is_array($trophyData)) {
                continue;
            }

            $trophies[] = PlayerAdvisableTrophy::fromArray($trophyData, $this->utility);
        }

        return $trophies;
    }

    private function buildPlatformClause(PlayerAdvisorFilter $filter): string
    {
        if (!$filter->hasPlatformFilters()) {
            return '';
        }

        return PlatformSql::buildOrClause($filter->getPlatforms());
    }

    private function resolveRarityColumn(PlayerAdvisorFilter $filter): string
    {
        return match ($filter->getSort()) {
            PlayerAdvisorSort::Difficulty => 'in_game_rarity_percent',
            PlayerAdvisorSort::Rarity => 'rarity_percent',
        };
    }
}
