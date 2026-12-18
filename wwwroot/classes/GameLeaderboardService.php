<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOStatement;
use PSN100\Game\GameDetails;

final readonly class GameLeaderboardService
{
    public const int PAGE_SIZE = 50;

    public function __construct(private PDO $database)
    {
    }

    public function getGame(int $gameId): ?GameDetails
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                tt.id,
                tt.np_communication_id,
                tt.name,
                tt.detail,
                tt.icon_url,
                tt.platform,
                tt.bronze,
                tt.silver,
                tt.gold,
                tt.platinum,
                tt.set_version,
                ttm.message,
                ttm.status,
                ttm.recent_players,
                ttm.owners_completed,
                ttm.owners,
                ttm.difficulty,
                ttm.psnprofiles_id,
                ttm.parent_np_communication_id,
                ttm.region,
                ttm.rarity_points,
                ttm.in_game_rarity_points,
                ttm.obsolete_ids
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE
                tt.id = :id
            SQL
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();

        $game = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($game)) {
            return null;
        }

        return GameDetails::fromArray($game);
    }

    public function getPlayerAccountId(string $onlineId): ?string
    {
        $onlineId = trim($onlineId);

        if ($onlineId === '') {
            return null;
        }

        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                account_id
            FROM
                player
            WHERE
                online_id = :online_id
            SQL
        );
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $accountId = $query->fetchColumn();

        if ($accountId === false) {
            return null;
        }

        return (string) $accountId;
    }

    public function getLeaderboardPlayerCount(string $npCommunicationId, GameLeaderboardFilter $filter): int
    {
        $normalStatus = PlayerStatus::NORMAL->value;

        $sql = <<<SQL
            SELECT
                COUNT(*)
            FROM
                trophy_title_player ttp
            JOIN player p ON p.account_id = ttp.account_id
            JOIN player_ranking r ON r.account_id = p.account_id
            WHERE
                ttp.np_communication_id = :np_communication_id
                AND p.status = {$normalStatus}
                AND r.ranking <= 10000
        SQL;

        $sql .= $this->buildFilterSql($filter);
        $sql .= $this->buildSortConditionSql($filter->getSort());

        $query = $this->database->prepare($sql);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $this->bindFilterParameters($query, $filter);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * @return GameLeaderboardRow[]
     */
    public function getLeaderboardRows(string $npCommunicationId, GameLeaderboardFilter $filter, int $limit): array
    {
        $normalStatus = PlayerStatus::NORMAL->value;

        $sql = <<<SQL
            SELECT
                p.account_id,
                p.avatar_url,
                p.country,
                p.online_id AS name,
                p.trophy_count_npwr,
                p.trophy_count_sony,
                ttp.bronze,
                ttp.silver,
                ttp.gold,
                ttp.platinum,
                ttp.progress,
                ttp.last_updated_date AS last_known_date,
                ttp.first_trophy_date,
                ttp.last_trophy_date
            FROM
                trophy_title_player ttp
            JOIN player p ON ttp.account_id = p.account_id
            JOIN player_ranking r ON p.account_id = r.account_id
            WHERE
                p.status = {$normalStatus}
                AND r.ranking <= 10000
                AND ttp.np_communication_id = :np_communication_id
        SQL;

        $sql .= $this->buildFilterSql($filter);
        $sql .= $this->buildSortConditionSql($filter->getSort());
        $sql .= $this->buildOrderBySql($filter->getSort());
        $sql .= ' LIMIT :offset, :limit';

        $query = $this->database->prepare($sql);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':offset', $filter->getOffset($limit), PDO::PARAM_INT);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $this->bindFilterParameters($query, $filter);
        $query->execute();

        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        return array_map(GameLeaderboardRow::fromArray(...), $rows);
    }

    /**
     * The fastest ranking only holds players at 100% with both trophy dates stored.
     */
    private function buildSortConditionSql(GameLeaderboardSort $sort): string
    {
        return match ($sort) {
            GameLeaderboardSort::Progress => '',
            GameLeaderboardSort::Fastest => ' AND ttp.progress = 100'
                . ' AND ttp.first_trophy_date IS NOT NULL'
                . ' AND ttp.last_trophy_date IS NOT NULL',
        };
    }

    private function buildOrderBySql(GameLeaderboardSort $sort): string
    {
        return match ($sort) {
            GameLeaderboardSort::Progress => <<<'SQL'

                ORDER BY
                    ttp.progress DESC,
                    ttp.platinum DESC,
                    ttp.gold DESC,
                    ttp.silver DESC,
                    ttp.bronze DESC,
                    ttp.last_updated_date
                SQL,
            // Shortest time from first to last trophy; ties go to whoever got there first.
            GameLeaderboardSort::Fastest => <<<'SQL'

                ORDER BY
                    TO_SECONDS(ttp.last_trophy_date) - TO_SECONDS(ttp.first_trophy_date),
                    ttp.last_trophy_date,
                    ttp.account_id
                SQL,
        };
    }

    private function buildFilterSql(GamePlayerFilter $filter): string
    {
        $clauses = '';

        if ($filter->hasCountry()) {
            $clauses .= " AND p.country = :country";
        }

        if ($filter->hasAvatar()) {
            $clauses .= " AND p.avatar_url = :avatar";
        }

        return $clauses;
    }

    private function bindFilterParameters(PDOStatement $query, GamePlayerFilter $filter): void
    {
        if ($filter->hasCountry()) {
            $query->bindValue(':country', (string) $filter->getCountry(), PDO::PARAM_STR);
        }

        if ($filter->hasAvatar()) {
            $query->bindValue(':avatar', (string) $filter->getAvatar(), PDO::PARAM_STR);
        }
    }
}
