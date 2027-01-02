<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Catalog\CatalogChange;
use PSN100\ChangelogWriter;
use PSN100\DatabaseTransaction;
use PSN100\Merge\MergedGameLock;
use PSN100\Merge\MergeProgress;
use PSN100\TrophyCalculator;
use PSN100\TrophyMetaStatus;
use RuntimeException;

/**
 * Marks trophies as unobtainable, or as obtainable again. An unobtainable trophy doesn't count, neither in its game nor
 * for the players who have earned it. A merged game follows when all of its versions have the same status.
 */
final readonly class TrophyStatusService
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private TrophyCalculator $calculator;

    private ChangelogWriter $changelog;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
        $this->calculator = new TrophyCalculator($database);
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * @return non-empty-list<int> all trophies in a game
     * @throws RuntimeException when there is no such game
     */
    public function findTrophyIds(int $gameId): array
    {
        $query = $this->database->prepare(
            'SELECT t.id
            FROM trophy_title tt
            JOIN trophy t ON t.np_communication_id = tt.np_communication_id
            WHERE tt.id = :id'
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();
        /** @var list<int> $trophyIds */
        $trophyIds = $query->fetchAll(PDO::FETCH_COLUMN);

        return $trophyIds !== []
            ? $trophyIds
            : throw new RuntimeException(sprintf('There is no game with id %d that has trophies.', $gameId));
    }

    /**
     * @param non-empty-list<int> $trophyIds
     * @return list<CatalogChange> nothing for the trophies that already had the status
     * @throws RuntimeException when there is no such trophy
     */
    public function save(array $trophyIds, TrophyMetaStatus $status, MergeProgress $progress): array
    {
        $games = $this->findGames($trophyIds);
        $save = function () use ($trophyIds, $status, $progress, $games): array {
            $progress->report(5, 'Waiting for the scans of the game…');
            MergedGameLock::claim($this->database, ...$games);
            $trophyIds = [...$trophyIds, ...$this->findFollowingTrophies($trophyIds, $status)];
            $changes = [];

            foreach ($this->saveStatus($trophyIds, $status) as $gameId => $trophies) {
                $this->calculator->recalculateChangedTrophies(
                    $trophies[0]['np_communication_id'],
                    array_column($trophies, 'id'),
                    $progress->countSteps(10, 95, 'Updating the players…')
                );
                $this->changelog->add($status->changeType(), $gameId);

                foreach ($trophies as $trophy) {
                    $changes[] = new CatalogChange(
                        $trophy['game'],
                        sprintf('%s (trophy %d)', $trophy['name'], $trophy['id']),
                        TrophyMetaStatus::from($trophy['status'])->label(),
                        $status->label()
                    );
                }
            }

            return $changes;
        };

        return DatabaseTransaction::runUntilDone($this->database, $save, $this->sleeper);
    }

    /**
     * @param non-empty-list<int> $trophyIds trophies that have got the status
     * @return array<string, non-empty-list<int>> the trophies in merged games that haven't followed them, because of
     *     another version, by the name of the game
     */
    public function findOtherMergedTrophies(array $trophyIds, TrophyMetaStatus $status): array
    {
        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare(
            "SELECT DISTINCT tt.name, t.id
            FROM trophy version
            JOIN trophy_merge merged ON merged.child_np_communication_id = version.np_communication_id
                AND merged.child_order_id = version.order_id
            JOIN trophy t ON t.np_communication_id = merged.parent_np_communication_id
                AND t.order_id = merged.parent_order_id
            JOIN trophy_meta tm ON tm.trophy_id = t.id AND tm.status <> ?
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            WHERE version.id IN ({$placeholders})
            ORDER BY tt.name, t.id"
        );
        $query->execute([$status->value, ...$trophyIds]);

        return $query->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
    }

    /**
     * @param non-empty-list<int> $trophyIds
     * @return non-empty-list<string> the NP communication IDs of the games that they are in, and of the merged games
     *     that those are versions of
     */
    private function findGames(array $trophyIds): array
    {
        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare(
            "SELECT t.id, t.np_communication_id, merged.parent_np_communication_id
            FROM trophy t
            LEFT JOIN trophy_merge merged ON merged.child_np_communication_id = t.np_communication_id
                AND merged.child_order_id = t.order_id
            WHERE t.id IN ({$placeholders})"
        );
        $query->execute($trophyIds);
        /** @var list<array{int, string, ?string}> $trophies */
        $trophies = $query->fetchAll(PDO::FETCH_NUM);
        $unknownIds = array_diff($trophyIds, array_column($trophies, 0));
        $games = array_filter([...array_column($trophies, 1), ...array_column($trophies, 2)], is_string(...));

        return $unknownIds === [] && $games !== []
            ? array_values(array_unique($games))
            : throw new RuntimeException(sprintf('There is no trophy with id %s.', implode(' or ', $unknownIds)));
    }

    /**
     * @param non-empty-list<int> $trophyIds trophies that are about to get the status
     * @return list<int> the trophies in merged games that will have the same status in all versions then
     */
    private function findFollowingTrophies(array $trophyIds, TrophyMetaStatus $status): array
    {
        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare(
            "SELECT DISTINCT t.id
            FROM trophy version
            JOIN trophy_merge merged ON merged.child_np_communication_id = version.np_communication_id
                AND merged.child_order_id = version.order_id
            JOIN trophy t ON t.np_communication_id = merged.parent_np_communication_id
                AND t.order_id = merged.parent_order_id
            WHERE version.id IN ({$placeholders}) AND NOT EXISTS (
                SELECT 1
                FROM trophy_merge other_merged
                JOIN trophy other ON other.np_communication_id = other_merged.child_np_communication_id
                    AND other.order_id = other_merged.child_order_id
                JOIN trophy_meta other_meta ON other_meta.trophy_id = other.id
                WHERE other_merged.parent_np_communication_id = t.np_communication_id
                    AND other_merged.parent_order_id = t.order_id
                    AND other_meta.status <> ?
                    AND other.id NOT IN ({$placeholders})
            )"
        );
        $query->execute([...$trophyIds, $status->value, ...$trophyIds]);
        /** @var list<int> $followingIds */
        $followingIds = $query->fetchAll(PDO::FETCH_COLUMN);

        return $followingIds;
    }

    /**
     * @param non-empty-list<int> $trophyIds
     * @return array<int, non-empty-list<array{
     *     game: string, np_communication_id: string, id: int, name: string, status: int
     * }>> the trophies that had another status, and have that one here, by game ID
     */
    private function saveStatus(array $trophyIds, TrophyMetaStatus $status): array
    {
        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare(
            "SELECT tt.id AS game_id, tt.name AS game, tt.np_communication_id, t.id, t.name, tm.status
            FROM trophy t
            JOIN trophy_meta tm ON tm.trophy_id = t.id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            WHERE t.id IN ({$placeholders}) AND tm.status <> ?
            ORDER BY tt.id, t.order_id"
        );
        $query->execute([...$trophyIds, $status->value]);
        $trophies = $query->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
        $update = $this->database->prepare(
            "UPDATE trophy_meta SET status = ? WHERE trophy_id IN ({$placeholders})"
        );
        $update->execute([$status->value, ...$trophyIds]);

        return $trophies;
    }
}
