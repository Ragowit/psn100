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

    /**
     * Counts from the stored totals per game instead of joining every earned trophy to its game.
     */
    public function countTrophies(int $accountId, PlayerLogFilter $filter): int
    {
        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $earned = TrophyTotalsSql::EARNED;

        $sql = <<<SQL
            SELECT COALESCE(SUM({$earned}), 0)
            FROM trophy_title_player ttp
            JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
            WHERE ttp.account_id = :account_id
                AND ttm.status != {$mergedStatus}
        SQL;

        $sql .= $this->buildPlatformClause($filter);

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * The inner query picks the trophies of the page and only reads the columns of trophy_earned that
     * idx_te_account_trophy holds, where a player's rows lie next to each other. Any other column, such
     * as progress, costs one random read per earned trophy: many seconds for large accounts.
     *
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
        $joinOrder = $this->resolveJoinOrder($filter);
        $platformClause = $this->buildPlatformClause($filter);
        $orderBy = match ($filter->getSort()) {
            PlayerLogSort::Date => 'earned_date DESC, trophy_id',
            PlayerLogSort::Rarity => 'rarity_percent, earned_date, trophy_id',
            PlayerLogSort::Difficulty => 'in_game_rarity_percent, earned_date, trophy_id',
        };

        $sql = <<<SQL
            SELECT
                page.earned,
                page.earned_date,
                page.trophy_id,
                t.type AS trophy_type,
                t.name AS trophy_name,
                t.detail AS trophy_detail,
                t.icon_url AS trophy_icon,
                page.rarity_percent,
                page.in_game_rarity_percent,
                page.trophy_status,
                t.progress_target_value,
                t.reward_name,
                t.reward_image_url,
                tt.id AS game_id,
                tt.name AS game_name,
                page.game_status,
                tt.icon_url AS game_icon,
                tt.platform
            FROM (
                SELECT /*+ JOIN_ORDER({$joinOrder}) JOIN_INDEX(te idx_te_account_trophy) */
                    te.trophy_id AS trophy_id,
                    te.earned,
                    te.earned_date,
                    tm.rarity_percent,
                    tm.in_game_rarity_percent,
                    tm.status AS trophy_status,
                    ttm.status AS game_status
                FROM trophy_title_player ttp
                JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
                JOIN trophy t ON t.np_communication_id = ttp.np_communication_id
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                JOIN trophy_earned te ON te.trophy_id = t.id AND te.account_id = ttp.account_id
                WHERE ttp.account_id = :account_id
                    AND ttm.status != {$mergedStatus}
                    AND tm.status != {$unobtainableStatus}
                    AND te.earned = 1{$platformClause}
                ORDER BY {$orderBy}
                LIMIT :offset, :limit
            ) page
            JOIN trophy t ON t.id = page.trophy_id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            ORDER BY {$orderBy}
        SQL;

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();

        return array_map(PlayerLogEntry::fromArray(...), $query->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * The newest trophies are found by reading the player's trophies by date until the page is full.
     * Every other page has to look at all trophies that match, so it starts from the player's games and
     * never reads the trophies of merged games: four of five trophies for the largest account. Left to
     * itself, MySQL can start from every game on a platform and read trophy_earned by its primary key,
     * which took that account 13 seconds.
     */
    private function resolveJoinOrder(PlayerLogFilter $filter): string
    {
        return $filter->isSort(PlayerLogSort::Date) && !$filter->hasPlatformFilters()
            ? 'te, t, ttm, tm'
            : 'ttp, ttm, tt, t, te, tm';
    }

    private function buildPlatformClause(PlayerLogFilter $filter): string
    {
        if (!$filter->hasPlatformFilters()) {
            return '';
        }

        return PlatformSql::buildOrClause($filter->getPlatforms());
    }
}
