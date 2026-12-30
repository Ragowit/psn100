<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\Catalog\StoredTitle;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogWriter;
use PSN100\DatabaseTransaction;

/**
 * Merges the versions of a game, so that the players of all of them have the merged game in common.
 */
final readonly class GameMerger
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private MergedGames $mergedGames;

    private ChangelogWriter $changelog;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
        $this->mergedGames = new MergedGames($database);
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * Connects the trophies that the method recognizes. This can be done again when a version has more trophies, or
     * with another method when the first was the wrong one. The trophies that are connected already stay so, except
     * for doubtful pairs that are in the way of what the method recognizes.
     *
     * @return list<string> what a person should look at, because the method may have been the wrong one
     * @throws MergeException when the games can't be merged
     */
    public function merge(
        int $childId,
        int $parentId,
        MergeMethod $method,
        MergeProgress $progress = new MergeProgress(),
    ): array {
        $childNpCommunicationId = $this->mergedGames->findNpCommunicationId($childId);
        $parentNpCommunicationId = $this->mergedGames->findNpCommunicationId($parentId);
        $merge = function () use (
            $childId,
            $childNpCommunicationId,
            $parentId,
            $parentNpCommunicationId,
            $method,
            $progress
        ): array {
            $progress->report(5, sprintf('Matching trophies by %s…', $method->value));
            $this->mergedGames->claim($parentNpCommunicationId, $childNpCommunicationId);
            $child = StoredTitle::load($this->database, $childNpCommunicationId);
            $parent = StoredTitle::load($this->database, $parentNpCommunicationId);
            $knownConnections = $this->mergedGames->fetchConnections($childNpCommunicationId);
            $connections = self::findConnections($child, $parent, $knownConnections, $method);

            if ($connections === []) {
                throw new MergeException('None of the trophies match, so the games were not merged.');
            }

            if (!$child->isMerged() || $connections !== $knownConnections) {
                $this->mergedGames->connect($child, $parentNpCommunicationId, $connections, $progress);
                $this->changelog->add(ChangelogEntryType::GAME_MERGE, $childId, $parentId);
            }

            return self::describeProblems($child, $parent, $connections);
        };

        return DatabaseTransaction::runUntilDone($this->database, $merge, $this->sleeper);
    }

    /**
     * Connects single trophies, for the ones that merge() can't recognize or has got wrong.
     *
     * @param non-empty-list<int> $childTrophyIds
     * @throws MergeException when there is no such trophy, or the games can't be merged
     */
    public function connectTrophies(int $parentTrophyId, array $childTrophyIds): void
    {
        [$parent, $parentOrderId] = $this->findTrophy($parentTrophyId);
        $connections = [];

        foreach ($childTrophyIds as $childTrophyId) {
            [$child, $childOrderId] = $this->findTrophy($childTrophyId);
            $connections[$child][$childOrderId] = $parentOrderId;
        }

        $connect = function () use ($parent, $connections): void {
            $this->mergedGames->claim($parent, ...array_keys($connections));

            foreach ($connections as $child => $childConnections) {
                $this->mergedGames->connect(
                    StoredTitle::load($this->database, $child),
                    $parent,
                    $childConnections + $this->mergedGames->fetchConnections($child),
                    new MergeProgress()
                );
            }
        };
        DatabaseTransaction::runUntilDone($this->database, $connect, $this->sleeper);
    }

    /**
     * @return array{string, int} the np communication id of its game, and its order id
     */
    private function findTrophy(int $trophyId): array
    {
        $query = $this->database->prepare('SELECT np_communication_id, order_id FROM trophy WHERE id = :id');
        $query->bindValue(':id', $trophyId, PDO::PARAM_INT);
        $query->execute();
        $trophy = $query->fetch(PDO::FETCH_ASSOC);

        return is_array($trophy)
            ? [(string) $trophy['np_communication_id'], (int) $trophy['order_id']]
            : throw new MergeException(sprintf('There is no trophy with id %d.', $trophyId));
    }

    /**
     * @param array<int, int> $connections the parent's order ids by the child's, before the merge
     * @return array<int, int> the same after it
     */
    private static function findConnections(
        StoredTitle $child,
        StoredTitle $parent,
        array $connections,
        MergeMethod $method,
    ): array {
        $pairs = $method->pair($child->trophies, $parent->trophies);

        foreach (TrophyMatcher::findDoubtfulPairs($child->trophies, $parent->trophies, $connections) as $doubtful) {
            if (isset($pairs[$doubtful->childOrderId]) || in_array($doubtful->parentOrderId, $pairs, true)) {
                unset($connections[$doubtful->childOrderId]);
            }
        }

        $connections += array_diff($pairs, $connections);
        ksort($connections);

        return $connections;
    }

    /**
     * @param array<int, int> $connections
     * @return list<string>
     */
    private static function describeProblems(StoredTitle $child, StoredTitle $parent, array $connections): array
    {
        $describe = static fn (array $trophy): string => sprintf('"%s" (trophy %d)', $trophy['name'], $trophy['id']);
        $problems = [];

        foreach (array_diff_key($child->trophies, $connections) as $trophy) {
            $problems[] = $describe($trophy) . ' couldn\'t be merged.';
        }

        foreach (TrophyMatcher::findDoubtfulPairs($child->trophies, $parent->trophies, $connections) as $doubtful) {
            [$which, $lookalike] = $doubtful->likelyParentOrderId === null
                ? ['which', $child->trophies[(int) $doubtful->likelyChildOrderId]]
                : ['but', $parent->trophies[$doubtful->likelyParentOrderId]];
            $problems[] = sprintf(
                '%s was merged with %s, %s looks like %s.',
                $describe($child->trophies[$doubtful->childOrderId]),
                $describe($parent->trophies[$doubtful->parentOrderId]),
                $which,
                $describe($lookalike)
            );
        }

        return $problems;
    }
}
