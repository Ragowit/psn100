<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\Catalog\StoredTitle;
use PSN100\CommaSeparatedValues;
use PSN100\GameAvailabilityStatus;
use PSN100\MergeNpCommunicationId;
use PSN100\Platform;
use PSN100\TrophyCalculator;

/**
 * Which games are merged, and which of their trophies are the same.
 *
 * A merged game, the parent, is a title that we have made. Its versions, the children, are Sony's titles. A version
 * can only be a part of one merged game, and each of its trophies is connected to one trophy there.
 */
final readonly class MergedGames
{
    private MergedTrophyCopier $trophyCopier;

    private TrophyCalculator $calculator;

    public function __construct(private PDO $database)
    {
        $this->trophyCopier = new MergedTrophyCopier($database);
        $this->calculator = new TrophyCalculator($database);
    }

    /**
     * @throws MergeException when there is no such game
     */
    public function findNpCommunicationId(int $gameId): string
    {
        $query = $this->database->prepare('SELECT np_communication_id FROM trophy_title WHERE id = :id');
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();
        $npCommunicationId = $query->fetchColumn();

        return is_string($npCommunicationId)
            ? $npCommunicationId
            : throw new MergeException(sprintf('There is no game with id %d.', $gameId));
    }

    public function findGameId(string $npCommunicationId): int
    {
        $query = $this->database->prepare(
            'SELECT id FROM trophy_title WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * Keeps everybody else from merging or copying the same games until the transaction is done. The scans of their
     * players wait too. This has to be the first thing in the transaction, see MergedGameLock.
     *
     * @throws MergeException when the children can't be versions of the parent
     */
    public function claim(string $parent, string ...$children): void
    {
        if (!MergeNpCommunicationId::matches($parent)) {
            throw new MergeException('Parent must be a merge title.');
        }

        if (array_any($children, MergeNpCommunicationId::matches(...))) {
            throw new MergeException("Child can't be a merge title.");
        }

        MergedGameLock::claim($this->database, $parent, ...$children);

        foreach ($children as $child) {
            $otherParent = $this->findParent($child);

            if ($otherParent !== null && $otherParent !== $parent) {
                throw new MergeException(sprintf(
                    'A child game can only have one parent. %s is already merged into %s.',
                    $child,
                    $otherParent
                ));
            }
        }
    }

    /**
     * @return string|null the merged game that a child is a version of
     */
    public function findParent(string $child): ?string
    {
        $query = $this->database->prepare(
            "SELECT parent_np_communication_id
            FROM trophy_title_meta
            WHERE np_communication_id = :child AND parent_np_communication_id <> ''
            UNION
            SELECT parent_np_communication_id
            FROM trophy_merge
            WHERE child_np_communication_id = :child"
        );
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->execute();
        $parent = $query->fetchColumn();

        return is_string($parent) ? $parent : null;
    }

    /**
     * @return list<string> the versions of a merged game
     */
    public function findChildren(string $parent): array
    {
        $query = $this->database->prepare(
            'SELECT np_communication_id
            FROM trophy_title_meta
            WHERE parent_np_communication_id = :parent
            UNION
            SELECT child_np_communication_id
            FROM trophy_merge
            WHERE parent_np_communication_id = :parent'
        );
        $query->bindValue(':parent', $parent, PDO::PARAM_STR);
        $query->execute();
        /** @var list<string> $children */
        $children = $query->fetchAll(PDO::FETCH_COLUMN);

        return $children;
    }

    /**
     * @return array<int, int> the parent's order ids by the child's
     */
    public function fetchConnections(string $child): array
    {
        $query = $this->database->prepare(
            'SELECT child_order_id, parent_order_id
            FROM trophy_merge
            WHERE child_np_communication_id = :child
            ORDER BY child_order_id'
        );
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->execute();

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * @return list<int> the order ids of the parent's trophies that a child has
     */
    public function findConnectedTrophies(string $parent): array
    {
        $query = $this->database->prepare(
            'SELECT DISTINCT parent_order_id FROM trophy_merge WHERE parent_np_communication_id = :parent'
        );
        $query->bindValue(':parent', $parent, PDO::PARAM_STR);
        $query->execute();

        return array_values(array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Connects the trophies of a claimed child to trophies in the parent, and merges the child if it isn't already.
     * The child's players get the trophies in the parent. What they only had there from a trophy that is connected to
     * another one now, or to none, is taken away.
     *
     * @param array<int, int> $connections The parent's order ids by the child's. The child's other trophies are not
     *     connected afterwards.
     */
    public function connect(StoredTitle $child, string $parent, array $connections, MergeProgress $progress): void
    {
        $npCommunicationId = $child->npCommunicationId;
        $known = $this->fetchConnections($npCommunicationId);
        $abandoned = array_diff_assoc($known, $connections);
        $this->deleteConnections($npCommunicationId, array_keys(array_diff_key($known, $connections)));
        $connections = array_diff_assoc($connections, $known);
        $this->saveConnections($npCommunicationId, $parent, $connections);
        $this->markAsMerged($npCommunicationId, $parent);
        $this->trophyCopier->takeBack($npCommunicationId, $parent, $abandoned);
        $this->trophyCopier->copy(
            $npCommunicationId,
            $parent,
            $connections,
            $progress->countSteps(15, 60, 'Copying the trophies of the players…')
        );

        if ($abandoned === [] && $child->isMerged()) {
            // The other players of the child have what they had before.
            $progress->report(60, 'Updating the players with these trophies…');
            $this->calculator->recalculateChangedTrophies($parent, $this->findTrophyIds($parent, $connections));

            return;
        }

        $this->calculator->recalculateMergedTitle(
            $parent,
            $npCommunicationId,
            $progress->countSteps(60, 95, 'Updating the players…')
        );
    }

    /**
     * Makes a claimed child a game of its own again, the opposite of connect(). What its players have in the parent
     * stays there, see MergedTrophyCopier::takeBack().
     *
     * @return array<int, int> its connections until now: the parent's order ids by the child's
     */
    public function disconnect(string $child): array
    {
        $connections = $this->fetchConnections($child);
        $this->deleteConnections($child, array_keys($connections));
        $query = $this->database->prepare(
            'UPDATE trophy_title_meta SET parent_np_communication_id = NULL WHERE np_communication_id = :child'
        );
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->execute();

        return $connections;
    }

    /**
     * Takes away the platforms that the parent only had because of a child that isn't connected anymore.
     */
    public function removePlatforms(string $child, string $parent): void
    {
        $platforms = array_diff($this->fetchPlatforms($child), $this->fetchPlatforms(...$this->findChildren($parent)));
        $this->savePlatforms($parent, array_diff($this->fetchPlatforms($parent), $platforms));
    }

    /**
     * @param list<int> $childOrderIds
     */
    private function deleteConnections(string $child, array $childOrderIds): void
    {
        if ($childOrderIds === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($childOrderIds), '?'));
        $query = $this->database->prepare(
            "DELETE FROM trophy_merge
            WHERE child_np_communication_id = ? AND child_order_id IN ({$placeholders})"
        );
        $query->execute([$child, ...$childOrderIds]);
    }

    /**
     * @param array<int, int> $connections
     */
    private function saveConnections(string $child, string $parent, array $connections): void
    {
        if ($connections === []) {
            return;
        }

        $rows = [];

        foreach ($connections as $childOrderId => $parentOrderId) {
            array_push($rows, $child, $childOrderId, $parent, $parentOrderId);
        }

        $placeholders = implode(', ', array_fill(0, count($connections), '(?, ?, ?, ?)'));
        $query = $this->database->prepare(
            "INSERT INTO trophy_merge (
                child_np_communication_id, child_order_id, parent_np_communication_id, parent_order_id
            )
            VALUES {$placeholders} AS new
            ON DUPLICATE KEY UPDATE parent_order_id = new.parent_order_id"
        );
        $query->execute($rows);
    }

    /**
     * The site only shows the child as a version of the parent after this, and the parent has the child's platforms.
     */
    private function markAsMerged(string $child, string $parent): void
    {
        $query = $this->database->prepare(
            "INSERT INTO trophy_title_meta (np_communication_id, message, status, parent_np_communication_id)
            VALUES (:child, '', :status, :parent) AS new
            ON DUPLICATE KEY UPDATE
                status = new.status,
                parent_np_communication_id = new.parent_np_communication_id"
        );
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->bindValue(':status', GameAvailabilityStatus::MERGED->value, PDO::PARAM_INT);
        $query->bindValue(':parent', $parent, PDO::PARAM_STR);
        $query->execute();

        $this->savePlatforms($parent, $this->fetchPlatforms($parent, $child));
    }

    /**
     * @return array<string> the platforms of all the games together
     */
    private function fetchPlatforms(string ...$npCommunicationIds): array
    {
        $placeholders = implode(', ', array_fill(0, count($npCommunicationIds), '?'));
        $query = $this->database->prepare(
            "SELECT platform FROM trophy_title WHERE np_communication_id IN ({$placeholders})"
        );
        $query->execute($npCommunicationIds);

        return array_unique(CommaSeparatedValues::parseTrimmed(implode(',', $query->fetchAll(PDO::FETCH_COLUMN))));
    }

    /**
     * @param array<string> $platforms
     */
    private function savePlatforms(string $npCommunicationId, array $platforms): void
    {
        $labels = Platform::labelOrder();
        $sortedPlatforms = [...array_intersect($labels, $platforms), ...array_diff($platforms, $labels)];
        $query = $this->database->prepare(
            'UPDATE trophy_title SET platform = :platform WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':platform', implode(',', $sortedPlatforms), PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * @param array<int> $orderIds
     * @return list<int>
     */
    private function findTrophyIds(string $npCommunicationId, array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($orderIds), '?'));
        $query = $this->database->prepare(
            "SELECT id FROM trophy WHERE np_communication_id = ? AND order_id IN ({$placeholders})"
        );
        $query->execute([$npCommunicationId, ...array_values($orderIds)]);

        return array_values(array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN)));
    }
}
