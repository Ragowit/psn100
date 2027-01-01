<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;

/**
 * Finds the merged games whose versions don't have the same trophies. Sony often gives new ones to one version before
 * the others, and sometimes the others never get them.
 */
final readonly class VersionDifferenceFinder
{
    private const int GAMES_PER_QUERY = 200;

    /** How many trophies there are in every title, and how many of them each version has in common with its game. */
    private const string COUNTS = <<<'SQL'
        WITH title AS (
            SELECT np_communication_id, COUNT(*) AS trophies
            FROM trophy
            GROUP BY np_communication_id
        ),
        version AS (
            SELECT child_np_communication_id AS np_communication_id,
                ANY_VALUE(parent_np_communication_id) AS game,
                COUNT(*) AS connected_trophies,
                COUNT(DISTINCT parent_order_id) AS game_trophies
            FROM trophy_merge
            GROUP BY child_np_communication_id
        )
        SQL;

    public function __construct(private PDO $database)
    {
    }

    /**
     * Counts the games that lack trophies that one of their versions has.
     */
    public function countGamesWithNewTrophies(): int
    {
        $query = $this->database->prepare(
            self::COUNTS . '
            SELECT COUNT(DISTINCT version.game)
            FROM version
            JOIN title ON title.np_communication_id = version.np_communication_id
            WHERE title.trophies > version.connected_trophies'
        );
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * @return array<string, VersionComparison> The comparisons that found a difference, by the np communication id of
     *     the merged game. The one with the newest trophies is first.
     */
    public function find(): array
    {
        $comparisons = [];

        foreach (array_chunk($this->findCandidates(), self::GAMES_PER_QUERY) as $games) {
            $gameTrophies = $this->fetchGameTrophies($games);

            foreach ($this->fetchVersions($games, $gameTrophies) as $game => $versions) {
                $comparison = VersionComparison::compare($gameTrophies[$game] ?? [], $versions);

                if ($comparison->findNewestTrophy() !== null) {
                    $comparisons[$game] = $comparison;
                }
            }
        }

        uasort(
            $comparisons,
            static fn (VersionComparison $left, VersionComparison $right): int
                => $right->findNewestTrophy() <=> $left->findNewestTrophy()
        );

        return $comparisons;
    }

    /**
     * @return list<string> the np communication ids of the games where the numbers of trophies aren't all the same
     */
    private function findCandidates(): array
    {
        $query = $this->database->prepare(
            self::COUNTS . '
            SELECT DISTINCT version.game
            FROM version
            JOIN title ON title.np_communication_id = version.np_communication_id
            JOIN title game ON game.np_communication_id = version.game
            WHERE title.trophies > version.connected_trophies OR game.trophies > version.game_trophies'
        );
        $query->execute();
        /** @var list<string> $games */
        $games = $query->fetchAll(PDO::FETCH_COLUMN);

        return $games;
    }

    /**
     * @param non-empty-list<string> $games
     * @return array<string, array<int, int>> the ids of the games' own trophies by order id
     */
    private function fetchGameTrophies(array $games): array
    {
        $placeholders = implode(', ', array_fill(0, count($games), '?'));
        $query = $this->database->prepare(
            "SELECT np_communication_id, order_id, id FROM trophy WHERE np_communication_id IN ({$placeholders})"
        );
        $query->execute($games);
        $trophies = [];

        while (is_array($row = $query->fetch(PDO::FETCH_NUM))) {
            $trophies[(string) $row[0]][(int) $row[1]] = (int) $row[2];
        }

        return $trophies;
    }

    /**
     * @param non-empty-list<string> $games
     * @param array<string, array<int, int>> $gameTrophies
     * @return array<string, array<string, array<int, int|null>>> by game, what VersionComparison compares
     */
    private function fetchVersions(array $games, array $gameTrophies): array
    {
        $placeholders = implode(', ', array_fill(0, count($games), '?'));
        $query = $this->database->prepare(
            "SELECT version.game, t.np_communication_id, t.id, merged.parent_order_id
            FROM (
                SELECT DISTINCT parent_np_communication_id AS game, child_np_communication_id AS np_communication_id
                FROM trophy_merge
                WHERE parent_np_communication_id IN ({$placeholders})
            ) version
            JOIN trophy t ON t.np_communication_id = version.np_communication_id
            LEFT JOIN trophy_merge merged ON merged.child_np_communication_id = t.np_communication_id
                AND merged.child_order_id = t.order_id"
        );
        $query->execute($games);
        $versions = [];

        while (is_array($row = $query->fetch(PDO::FETCH_NUM))) {
            $game = (string) $row[0];
            $versions[$game][(string) $row[1]][(int) $row[2]] = $row[3] === null
                ? null
                : ($gameTrophies[$game][(int) $row[3]] ?? null);
        }

        return $versions;
    }
}
