<?php

declare(strict_types=1);

namespace PSN100;

abstract readonly class AbstractPlayerLeaderboardService implements PlayerLeaderboardDataProvider
{
    public const int PAGE_SIZE = 50;

    private const string COUNT_SQL =
        <<<'SQL'
        SELECT
            COUNT(*)
        FROM
            player_ranking r
        JOIN player p ON p.account_id = r.account_id
        WHERE
            p.status = 
        SQL . PlayerStatus::NORMAL->value;

    public function __construct(final protected \PDO $database)
    {
    }

    #[\Override]
    final public function countPlayers(PlayerLeaderboardFilter $filter): int
    {
        $cachedTotal = $this->fetchCachedTotal($filter);
        if ($cachedTotal !== null) {
            return $cachedTotal;
        }

        $query = $this->database->prepare(self::COUNT_SQL . $this->buildFilterSql($filter));
        $this->bindFilterParameters($query, $filter);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    #[\Override]
    final public function getPlayers(PlayerLeaderboardFilter $filter, int $limit = self::PAGE_SIZE): array
    {
        return $this->fetchPlayerRows($filter, $limit, false);
    }

    final public function getPlayersWithTotal(
        PlayerLeaderboardFilter $filter,
        int $limit = self::PAGE_SIZE,
    ): PlayerLeaderboardQueryResult {
        $cachedTotal = $this->fetchCachedTotal($filter);
        if ($cachedTotal !== null) {
            return new PlayerLeaderboardQueryResult($this->fetchPlayerRows($filter, $limit, false), $cachedTotal);
        }

        $rows = $this->fetchPlayerRows($filter, $limit, true);

        if ($rows === []) {
            return new PlayerLeaderboardQueryResult([], null);
        }

        $firstRow = array_first($rows);
        $totalPlayers = is_numeric($firstRow['total_rows'] ?? null)
            ? max(0, (int) $firstRow['total_rows'])
            : null;

        $players = array_map(
            static function (array $row): array {
                unset($row['total_rows']);

                return $row;
            },
            $rows
        );

        return new PlayerLeaderboardQueryResult($players, $totalPlayers);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchPlayerRows(
        PlayerLeaderboardFilter $filter,
        int $limit,
        bool $includeTotalCount,
    ): array {
        $normalStatus = PlayerStatus::NORMAL->value;
        $totalCountProjection = $includeTotalCount ? ', COUNT(*) OVER() AS total_rows' : '';

        $sql = <<<SQL
            SELECT
                {$this->getPlayerProjection()},
                {$this->getRankingProjection()}{$totalCountProjection}
            FROM
                player_ranking r
            JOIN player p ON p.account_id = r.account_id
            WHERE
                p.status = {$normalStatus}
        SQL;

        $sql .= $this->buildFilterSql($filter);

        $sql .= <<<SQL
            ORDER BY
                {$this->getOrderByExpression()}
            LIMIT :limit OFFSET :offset
        SQL;

        $query = $this->database->prepare($sql);
        $query->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $query->bindValue(':offset', $filter->getOffset($limit), \PDO::PARAM_INT);
        $this->bindFilterParameters($query, $filter);
        $query->execute();

        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * Ranked player total stored by PlayerRankingUpdater after each ranking
     * rebuild, so a page view does not count every ranked player. Returns null
     * when the live count must be used: for the avatar filter, and while
     * player_ranking_total is missing or not filled yet.
     */
    private function fetchCachedTotal(PlayerLeaderboardFilter $filter): ?int
    {
        if ($filter->hasAvatar()) {
            return null;
        }

        try {
            $query = $this->database->prepare(
                <<<'SQL'
                SELECT
                    COUNT(*) AS countries,
                    COALESCE(SUM(players), 0) AS players,
                    COALESCE(SUM(CASE WHEN country = :country THEN players ELSE 0 END), 0) AS country_players
                FROM
                    player_ranking_total
                SQL
            );
            $query->bindValue(':country', (string) $filter->getCountry(), \PDO::PARAM_STR);
            $query->execute();
            $row = $query->fetch(\PDO::FETCH_ASSOC);
        } catch (\PDOException $exception) {
            if (self::isMissingTable($exception)) {
                return null;
            }

            throw $exception;
        }

        if (!is_array($row) || (int) $row['countries'] === 0) {
            return null;
        }

        return (int) ($filter->hasCountry() ? $row['country_players'] : $row['players']);
    }

    private static function isMissingTable(\PDOException $exception): bool
    {
        return ($exception->errorInfo[1] ?? null) === 1146
            || str_contains($exception->getMessage(), 'no such table');
    }

    #[\Override]
    final public function getPageSize(): int
    {
        return self::PAGE_SIZE;
    }

    abstract protected function getRankingProjection(): string;

    abstract protected function getOrderByExpression(): string;

    /**
     * Explicit player columns used by the leaderboard row mappers.
     * Avoid SELECT p.* so about_me and unused rarity buckets are not fetched.
     */
    abstract protected function getPlayerProjection(): string;

    final protected function buildFilterSql(PlayerLeaderboardFilter $filter): string
    {
        $clauses = [];

        if ($filter->hasCountry()) {
            $clauses[] = 'p.country = :country';
        }

        if ($filter->hasAvatar()) {
            $clauses[] = 'p.avatar_url = :avatar';
        }

        if ($clauses === []) {
            return '';
        }

        return ' AND ' . implode(' AND ', $clauses);
    }

    final protected function bindFilterParameters(\PDOStatement $query, PlayerLeaderboardFilter $filter): void
    {
        if ($filter->hasCountry()) {
            $query->bindValue(':country', (string) $filter->getCountry(), \PDO::PARAM_STR);
        }

        if ($filter->hasAvatar()) {
            $query->bindValue(':avatar', (string) $filter->getAvatar(), \PDO::PARAM_STR);
        }
    }
}
