<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameRecentPlayersQueryBuilder
{
    private const string BASE_QUERY_PREFIX = <<<'SQL'
        WITH eligible_players AS (
            SELECT
                p.account_id,
                p.avatar_url,
                p.country,
                p.online_id,
                p.trophy_count_npwr,
                p.trophy_count_sony
            FROM player p
            JOIN player_ranking r ON r.account_id = p.account_id
            WHERE p.status = 
        SQL;

    private const string BASE_QUERY_SUFFIX = <<<'SQL'
              AND r.ranking <= 10000
        )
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
            ttp.last_trophy_date
        FROM trophy_title_player ttp
        JOIN eligible_players p ON p.account_id = ttp.account_id
        WHERE ttp.np_communication_id = :np_communication_id
    SQL;

    private const string ORDER_BY_LAST_UPDATED_QUERY = <<<'SQL'
        ORDER BY
            ttp.last_updated_date DESC
        LIMIT :limit
    SQL;

    private const string COMPLETED_CONDITION = ' AND ttp.progress = 100 AND ttp.last_trophy_date IS NOT NULL';

    private const string ORDER_BY_LAST_TROPHY_QUERY = <<<'SQL'
        ORDER BY
            ttp.last_trophy_date DESC,
            ttp.account_id
        LIMIT :limit
    SQL;

    private int $limit;

    public function __construct(
        private GamePlayerFilter $filter,
        int $limit,
        private GameRecentPlayersView $view = GameRecentPlayersView::All,
    ) {
        $this->limit = max(1, $limit);
    }

    public function prepare(\PDO $database, string $npCommunicationId): \PDOStatement
    {
        $query = $database->prepare($this->buildSql());
        $query->bindValue(':np_communication_id', $npCommunicationId, \PDO::PARAM_STR);
        $query->bindValue(':limit', $this->limit, \PDO::PARAM_INT);
        $this->bindFilterParameters($query);

        return $query;
    }

    private function buildSql(): string
    {
        return self::BASE_QUERY_PREFIX
            . PlayerStatus::NORMAL->value
            . self::BASE_QUERY_SUFFIX
            . $this->buildFilterSql()
            . match ($this->view) {
                GameRecentPlayersView::All => self::ORDER_BY_LAST_UPDATED_QUERY,
                GameRecentPlayersView::Completed => self::COMPLETED_CONDITION . self::ORDER_BY_LAST_TROPHY_QUERY,
            };
    }

    private function buildFilterSql(): string
    {
        $clauses = [];

        if ($this->filter->hasCountry()) {
            $clauses[] = 'p.country = :country';
        }

        if ($this->filter->hasAvatar()) {
            $clauses[] = 'p.avatar_url = :avatar';
        }

        if ($clauses === []) {
            return '';
        }

        return ' AND ' . implode(' AND ', $clauses);
    }

    private function bindFilterParameters(\PDOStatement $query): void
    {
        if ($this->filter->hasCountry()) {
            $query->bindValue(':country', (string) $this->filter->getCountry(), \PDO::PARAM_STR);
        }

        if ($this->filter->hasAvatar()) {
            $query->bindValue(':avatar', (string) $this->filter->getAvatar(), \PDO::PARAM_STR);
        }
    }
}
