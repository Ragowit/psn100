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
 * for the players who have earned it.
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
     * @param non-empty-list<int> $trophyIds
     * @return non-empty-list<string> the NP communication IDs of the games that they are in
     */
    private function findGames(array $trophyIds): array
    {
        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare(
            "SELECT id, np_communication_id FROM trophy WHERE id IN ({$placeholders})"
        );
        $query->execute($trophyIds);
        /** @var array<int, string> $games */
        $games = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $unknownIds = array_diff($trophyIds, array_keys($games));

        return $unknownIds === [] && $games !== []
            ? array_values(array_unique($games))
            : throw new RuntimeException(sprintf('There is no trophy with id %s.', implode(' or ', $unknownIds)));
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
