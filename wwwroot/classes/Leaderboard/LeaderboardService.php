<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PDO;
use PDOStatement;
use PSN100\Paginator;
use PSN100\PlayerListFilter;
use PSN100\PlayerStatus;

final readonly class LeaderboardService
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

    public function __construct(private PDO $database, private int $deepOffset = self::DEEP_OFFSET)
    {
    }

    /**
     * PlayerRankingUpdater stores the number of ranked players per country each time it updates the rankings,
     * so only the players with a certain avatar have to be counted.
     */
    public function countPlayers(PlayerListFilter $filter): int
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

    /**
     * The rank of each player is the one in the country that the list is filtered by, if any.
     *
     * @return list<LeaderboardRow>
     */
    public function getRows(Leaderboard $leaderboard, PlayerListFilter $filter, Paginator $paginator): array
    {
        $normalStatus = PlayerStatus::NORMAL->value;
        $order = 'r.' . $leaderboard->getRankColumn(false);
        $rank = 'r.' . $leaderboard->getRankColumn($filter->hasCountry());
        $rankLastWeek = 'p.' . $leaderboard->getLastWeekColumn($filter->hasCountry());
        $points = 'p.' . $leaderboard->getPointsColumn();
        $trophies = 'p.' . implode(', p.', $leaderboard->getTrophyColumns());

        // Few players share an avatar, so it is always faster to find them first and sort them.
        $findsPlayersFirst = $filter->hasAvatar()
            || ($filter->hasCountry() && $paginator->getOffset() > $this->deepOffset);
        $hint = $findsPlayersFirst ? self::PLAYERS_FIRST : '';

        // Find the page's account IDs first, so that names and trophies are only read for the players shown.
        // Players can share a rank; the account ID keeps their order, and thereby the pages, stable.
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                p.online_id,
                p.avatar_url,
                p.country,
                p.level,
                p.progress,
                p.trophy_count_npwr < p.trophy_count_sony AS has_hidden_trophies,
                {$trophies},
                {$points} AS leaderboard_points,
                {$rank} AS current_rank,
                {$rankLastWeek} AS last_week_rank
            FROM (
                SELECT {$hint}
                    r.account_id
                FROM
                    player_ranking r{$this->buildFilterJoin($filter)}
                ORDER BY
                    {$order}, r.account_id
                LIMIT :limit OFFSET :offset
            ) page
            JOIN player_ranking r ON r.account_id = page.account_id
            JOIN player p ON p.account_id = page.account_id
            WHERE
                p.status = {$normalStatus}
            ORDER BY
                {$order}, r.account_id
            SQL
        );
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $this->bindFilterParameters($query, $filter);
        $query->execute();

        $rows = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $player) {
            $currentRank = (int) $player['current_rank'];
            $rows[] = new LeaderboardRow(
                onlineId: (string) $player['online_id'],
                avatarUrl: (string) $player['avatar_url'],
                country: (string) $player['country'],
                level: (int) $player['level'],
                progress: (int) $player['progress'],
                hasHiddenTrophies: (bool) $player['has_hidden_trophies'],
                trophies: LeaderboardTrophies::fromPlayer($leaderboard, $player),
                points: (int) $player['leaderboard_points'],
                rank: $currentRank,
                rankChange: RankChange::fromRanks($currentRank, (int) $player['last_week_rank']),
            );
        }

        return $rows;
    }

    private function buildFilterJoin(PlayerListFilter $filter): string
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
