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
        return new GameService($this->database)->getGame($gameId);
    }

    public function getPlayerAccountId(string $onlineId): ?string
    {
        return (new GamePlayerProgressService($this->database))->getPlayerAccountId($onlineId);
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
    public function getLeaderboardRows(
        string $npCommunicationId,
        GameLeaderboardFilter $filter,
        Paginator $paginator
    ): array {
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
        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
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

    private function buildFilterSql(PlayerListFilter $filter): string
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

    private function bindFilterParameters(PDOStatement $query, PlayerListFilter $filter): void
    {
        if ($filter->hasCountry()) {
            $query->bindValue(':country', (string) $filter->getCountry(), PDO::PARAM_STR);
        }

        if ($filter->hasAvatar()) {
            $query->bindValue(':avatar', (string) $filter->getAvatar(), PDO::PARAM_STR);
        }
    }
}
