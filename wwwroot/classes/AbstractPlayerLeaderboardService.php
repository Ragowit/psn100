<?php

declare(strict_types=1);

namespace PSN100;

abstract readonly class AbstractPlayerLeaderboardService implements PlayerLeaderboardDataProvider
{
    public const int PAGE_SIZE = 50;

    /**
     * Up to this offset MySQL picks the best way to read a country's page by itself. Beyond it, following the
     * ranking until the page is found gets slow, while finding all players of the country and sorting them
     * takes the same time for any page.
     */
    private const int DEEP_OFFSET = 5_000;

    /**
     * Finds the players with the most selective index only. Combining the ones on avatar and country would read
     * every player of the country.
     */
    private const string PLAYERS_FIRST = '/*+ JOIN_ORDER(p, r) NO_INDEX_MERGE(p) */';

    public function __construct(final protected \PDO $database, private int $deepOffset = self::DEEP_OFFSET)
    {
    }

    /**
     * PlayerRankingUpdater stores the number of ranked players per country each time it updates the rankings,
     * so only the players with a certain avatar have to be counted.
     */
    #[\Override]
    final public function countPlayers(PlayerLeaderboardFilter $filter): int
    {
        $query = $this->database->prepare(match (true) {
            $filter->hasAvatar() => 'SELECT ' . self::PLAYERS_FIRST . ' COUNT(*) FROM player_ranking r'
                . $this->buildFilterJoin($filter),
            $filter->hasCountry() => 'SELECT players FROM player_ranking_total WHERE country = :country',
            default => 'SELECT SUM(players) FROM player_ranking_total',
        });
        $this->bindFilterParameters($query, $filter);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    #[\Override]
    final public function getPlayers(PlayerLeaderboardFilter $filter, Paginator $paginator): array
    {
        $normalStatus = PlayerStatus::NORMAL->value;
        $ranking = $this->getOrderByExpression();

        // Few players share an avatar, so it is always faster to find them first and sort them.
        $findsPlayersFirst = $filter->hasAvatar()
            || ($filter->hasCountry() && $paginator->getOffset() > $this->deepOffset);
        $hint = $findsPlayersFirst ? self::PLAYERS_FIRST : '';

        // Find the page's account IDs first, so that names and trophies are only read for the players shown.
        // Players can share a rank; the account ID keeps their order, and thereby the pages, stable.
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                {$this->getPlayerProjection()},
                {$this->getRankingProjection()}
            FROM (
                SELECT {$hint}
                    r.account_id
                FROM
                    player_ranking r{$this->buildFilterJoin($filter)}
                ORDER BY
                    {$ranking}, r.account_id
                LIMIT :limit OFFSET :offset
            ) page
            JOIN player_ranking r ON r.account_id = page.account_id
            JOIN player p ON p.account_id = page.account_id
            WHERE
                p.status = {$normalStatus}
            ORDER BY
                {$ranking}, r.account_id
            SQL
        );
        $query->bindValue(':limit', $paginator->getLimit(), \PDO::PARAM_INT);
        $query->bindValue(':offset', $paginator->getOffset(), \PDO::PARAM_INT);
        $this->bindFilterParameters($query, $filter);
        $query->execute();

        return $query->fetchAll(\PDO::FETCH_ASSOC);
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

    private function buildFilterJoin(PlayerLeaderboardFilter $filter): string
    {
        $conditions = [];

        if ($filter->hasCountry()) {
            $conditions[] = 'p.country = :country';
        }

        if ($filter->hasAvatar()) {
            $conditions[] = 'p.avatar_url = :avatar';
        }

        if ($conditions === []) {
            return '';
        }

        return ' JOIN player p ON p.account_id = r.account_id AND p.status = ' . PlayerStatus::NORMAL->value
            . ' AND ' . implode(' AND ', $conditions);
    }

    private function bindFilterParameters(\PDOStatement $query, PlayerLeaderboardFilter $filter): void
    {
        if ($filter->hasCountry()) {
            $query->bindValue(':country', (string) $filter->getCountry(), \PDO::PARAM_STR);
        }

        if ($filter->hasAvatar()) {
            $query->bindValue(':avatar', (string) $filter->getAvatar(), \PDO::PARAM_STR);
        }
    }
}
