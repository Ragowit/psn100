<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

readonly class PlayerLogService
{
    public const int PAGE_SIZE = 50;

    public function __construct(private PDO $database)
    {
    }

    public function countTrophies(int $accountId, PlayerLogFilter $filter): int
    {
        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $unobtainableStatus = TrophyMetaStatus::Unobtainable->value;

        $sql = <<<SQL
            SELECT COUNT(*)
            FROM trophy_earned te
            JOIN trophy t ON t.id = te.trophy_id
            LEFT JOIN trophy_meta tm ON tm.trophy_id = t.id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
            WHERE ttm.status != {$mergedStatus}
                AND te.account_id = :account_id
                AND te.earned = 1
                AND (tm.status IS NULL OR tm.status != {$unobtainableStatus})
        SQL;

        $sql .= $this->buildPlatformClause($filter);

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * @return PlayerLogEntry[]
     */
    public function getTrophies(
        int $accountId,
        PlayerLogFilter $filter,
        int $offset,
        int $limit = self::PAGE_SIZE
    ): array {
        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $unobtainableStatus = TrophyMetaStatus::Unobtainable->value;

        // Everything read from trophy_earned must be in idx_te_account_trophy. Any other column, such
        // as progress, costs one random row read per earned trophy: many seconds for large accounts.
        $sql = <<<SQL
            SELECT
                te.earned,
                te.earned_date,
                t.id AS trophy_id,
                t.type AS trophy_type,
                t.name AS trophy_name,
                t.detail AS trophy_detail,
                t.icon_url AS trophy_icon,
                tm.rarity_percent,
                tm.in_game_rarity_percent,
                tm.status AS trophy_status,
                t.progress_target_value,
                t.reward_name,
                t.reward_image_url,
                tt.id AS game_id,
                tt.name AS game_name,
                ttm.status AS game_status,
                tt.icon_url AS game_icon,
                tt.platform
            FROM trophy_earned te
            JOIN trophy t ON t.id = te.trophy_id
            LEFT JOIN trophy_meta tm ON tm.trophy_id = t.id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
            WHERE ttm.status != {$mergedStatus}
                AND te.account_id = :account_id
                AND te.earned = 1
                AND (tm.status IS NULL OR tm.status != {$unobtainableStatus})
        SQL;

        $sql .= $this->buildPlatformClause($filter);
        $sql .= $this->buildOrderByClause($filter);
        $sql .= PHP_EOL . '            LIMIT :offset, :limit';

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();

        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }

        return array_map(PlayerLogEntry::fromArray(...), $rows);
    }

    private function buildPlatformClause(PlayerLogFilter $filter): string
    {
        if (!$filter->hasPlatformFilters()) {
            return '';
        }

        return PlatformSql::buildOrClause($filter->getPlatforms());
    }

    private function buildOrderByClause(PlayerLogFilter $filter): string
    {
        return match ($filter->getSort()) {
            PlayerLogSort::Rarity => PHP_EOL . '            ORDER BY tm.rarity_percent, te.earned_date',
            PlayerLogSort::Difficulty => PHP_EOL . '            ORDER BY tm.in_game_rarity_percent, te.earned_date',
            default => PHP_EOL . '            ORDER BY te.earned_date DESC',
        };
    }
}
