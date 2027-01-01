<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * Finds the trophies that only some versions of a merged game have.
 *
 * Sony gives new trophies a list of their own when the first list is full. Such lists have no trophies in common, and
 * they are the whole game together. What one of them has is therefore not missing in the others.
 */
final readonly class VersionComparison
{
    /**
     * @param array<string, VersionDifference> $versions by np communication id
     * @param list<int> $unusedTrophies the ids of the merged game's trophies that no version has
     */
    private function __construct(
        public array $versions,
        public array $unusedTrophies,
    ) {
    }

    /**
     * @param array<int> $gameTrophies the ids of the merged game's trophies
     * @param array<string, array<int, int|null>> $versions By np communication id: the ids of the merged game's
     *     trophies by those of the version. Null for a trophy that isn't connected.
     */
    #[\NoDiscard]
    public static function compare(array $gameTrophies, array $versions): self
    {
        $newTrophies = array_map(
            static fn (array $trophies): array => array_keys($trophies, null, true),
            $versions
        );
        $connections = array_map(
            static fn (array $trophies): array => array_filter($trophies, is_int(...)),
            $versions
        );
        $connectedTrophies = array_map(
            static fn (array $trophies): array => array_fill_keys($trophies, true),
            $connections
        );
        $usedTrophies = array_replace([], ...array_values($connectedTrophies));
        $newCounts = [];
        $differences = [];

        foreach ($versions as $npCommunicationId => $trophies) {
            // A trophy can be new too when it is connected to the same one as another.
            $newCounts[$npCommunicationId] = count($trophies) - count($connectedTrophies[$npCommunicationId]);
        }

        foreach ($connectedTrophies as $npCommunicationId => $trophies) {
            $otherParts = array_filter(
                $connectedTrophies,
                static fn (array $others): bool => array_intersect_key($trophies, $others) === []
            );
            $newCount = $newCounts[$npCommunicationId] + array_sum(array_intersect_key($newCounts, $otherParts));
            $differences[$npCommunicationId] = new VersionDifference(
                $newTrophies[$npCommunicationId],
                array_keys(array_diff_key($usedTrophies, $trophies, ...array_values($otherParts))),
                array_any($newTrophies, static fn (array $others): bool => count($others) > $newCount),
                self::findDoubled($connections[$npCommunicationId])
            );
        }

        return new self($differences, array_values(array_diff($gameTrophies, array_keys($usedTrophies))));
    }

    public function hasNewTrophies(): bool
    {
        return array_any($this->versions, static fn (VersionDifference $version): bool => $version->newTrophies !== []);
    }

    /**
     * Whether no version is waiting for trophies that another one has, and that the merged game lacks.
     */
    public function everyVersionHasNewTrophies(): bool
    {
        return $this->hasNewTrophies()
            && !array_any($this->versions, static fn (VersionDifference $version): bool => $version->lacksNewTrophies);
    }

    /**
     * The versions that may have the trophies that they lack, because others are new, or connected to the same one.
     *
     * @return list<string> their np communication ids
     */
    public function findVersionsToConnect(): array
    {
        return array_keys(array_filter(
            $this->versions,
            fn (VersionDifference $version): bool => [...$version->newTrophies, ...$version->doubledTrophies] !== []
                && ($version->missingTrophies !== [] || $this->unusedTrophies !== [])
        ));
    }

    /**
     * The versions that lack a trophy which another one has.
     *
     * @return list<string> their np communication ids
     */
    public function findIncompleteVersions(): array
    {
        return array_keys(array_filter(
            $this->versions,
            static fn (VersionDifference $version): bool => $version->missingTrophies !== []
                || $version->lacksNewTrophies
        ));
    }

    /**
     * Finds the trophies that the merged game has twice: they look the same, and no version has both.
     *
     * @param array<int, array<string, int|string|null>> $trophies at least those that a version lacks, by id
     * @return list<int> the id of one of the two
     */
    public function findDuplicates(array $trophies): array
    {
        $missingTrophies = array_map(
            static fn (VersionDifference $version): array => array_flip($version->missingTrophies),
            $this->versions
        );
        $trophies = array_intersect_key($trophies, array_replace([], ...array_values($missingTrophies)));
        $duplicates = [];

        foreach ($missingTrophies as $missing) {
            $pairs = TrophyMatcher::pairAlike(
                array_intersect_key($trophies, $missing),
                array_diff_key($trophies, $missing)
            );

            foreach ($pairs as $trophyId => $otherId) {
                $areNeverTogether = array_all(
                    $missingTrophies,
                    static fn (array $ids): bool => isset($ids[$trophyId]) || isset($ids[$otherId])
                );

                if ($areNeverTogether) {
                    $duplicates[] = min($trophyId, $otherId);
                }
            }
        }

        return array_values(array_unique($duplicates));
    }

    /**
     * @return list<int> the ids of the trophies that not all have
     */
    public function findTrophies(): array
    {
        $trophyIds = $this->unusedTrophies;

        foreach ($this->versions as $version) {
            $trophyIds = [...$trophyIds, ...$version->newTrophies, ...$version->missingTrophies];
        }

        return $trophyIds;
    }

    /**
     * @return int|null the highest id of the trophies that not all have, or null when there is no difference
     */
    public function findNewestTrophy(): ?int
    {
        $trophyIds = $this->findTrophies();

        return $trophyIds === [] ? null : max($trophyIds);
    }

    /**
     * @param array<int, int> $connections the ids of the merged game's trophies by those of a version
     * @return list<int> the ids of the version's trophies that are connected to the same one as another of them
     */
    private static function findDoubled(array $connections): array
    {
        return array_keys(array_intersect($connections, array_diff_key($connections, array_unique($connections))));
    }
}
