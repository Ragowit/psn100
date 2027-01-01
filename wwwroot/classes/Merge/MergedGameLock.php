<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\DatabaseTransaction;

/**
 * Keeps merges and scans apart. Both change what the players have in a merged game, and begin with a lock on the rows
 * of the games in trophy_title_meta. The other one has to wait until the transaction is done. It is the same for
 * everything else that changes what all players of a game have.
 */
final readonly class MergedGameLock
{
    /**
     * For a merge, or for anything but a scan. This has to be the first thing in the transaction. What is read
     * afterwards is then no older than the last merge.
     */
    public static function claim(PDO $database, string $game, string ...$otherGames): void
    {
        self::lock($database, [$game, ...array_values($otherGames)], 'FOR UPDATE');
    }

    /**
     * For a scan, which changes what one player has in a version, and in the merged game that it is a part of. Other
     * scans don't have to wait.
     *
     * @param \Closure(list<string>): void $work Receives the merged game, or an empty list. Everything that it does is
     *     saved, or nothing of it.
     */
    public static function runForVersion(PDO $database, string $version, \Closure $work): void
    {
        do {
            $mergedGames = self::findMergedGames($database, $version);
            $isDone = DatabaseTransaction::run(
                $database,
                static function () use ($database, $version, $mergedGames, $work): bool {
                    self::lock($database, [...$mergedGames, $version], 'FOR SHARE');

                    // The version can have been merged, or taken out of the merged game, right before.
                    if (self::findMergedGames($database, $version) !== $mergedGames) {
                        return false;
                    }

                    $work($mergedGames);

                    return true;
                }
            );
        } while (!$isDone);
    }

    /**
     * @return list<string> the merged game that a version is a part of, or nothing
     */
    public static function findMergedGames(PDO $database, string $version): array
    {
        $query = $database->prepare(
            'SELECT DISTINCT parent_np_communication_id
            FROM trophy_merge
            WHERE child_np_communication_id = :version
            ORDER BY parent_np_communication_id'
        );
        $query->bindValue(':version', $version, PDO::PARAM_STR);
        $query->execute();
        /** @var list<string> $mergedGames */
        $mergedGames = $query->fetchAll(PDO::FETCH_COLUMN);

        return $mergedGames;
    }

    /**
     * Everybody locks the rows in the same order, so that no two can wait for each other.
     *
     * @param non-empty-list<string> $titles
     */
    private static function lock(PDO $database, array $titles, string $strength): void
    {
        $placeholders = implode(', ', array_fill(0, count($titles), '?'));
        $query = $database->prepare(
            "SELECT np_communication_id
            FROM trophy_title_meta
            WHERE np_communication_id IN ({$placeholders})
            ORDER BY np_communication_id
            {$strength}"
        );
        $query->execute($titles);
        $query->fetchAll();
    }
}
