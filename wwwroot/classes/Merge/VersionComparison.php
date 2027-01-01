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
        $connectedTrophies = array_map(
            static fn (array $trophies): array => array_fill_keys(array_filter($trophies, is_int(...)), true),
            $versions
        );
        $usedTrophies = array_replace([], ...array_values($connectedTrophies));
        $differences = [];

        foreach ($connectedTrophies as $npCommunicationId => $trophies) {
            $otherParts = array_filter(
                $connectedTrophies,
                static fn (array $others): bool => array_intersect_key($trophies, $others) === []
            );
            $newCount = count($newTrophies[$npCommunicationId])
                + array_sum(array_map(count(...), array_intersect_key($newTrophies, $otherParts)));
            $differences[$npCommunicationId] = new VersionDifference(
                $newTrophies[$npCommunicationId],
                array_keys(array_diff_key($usedTrophies, $trophies, ...array_values($otherParts))),
                array_any($newTrophies, static fn (array $others): bool => count($others) > $newCount)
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
     * The versions whose new trophies the merged game may have already, because there are others that they lack.
     *
     * @return list<string> their np communication ids
     */
    public function findVersionsToConnect(): array
    {
        return array_keys(array_filter(
            $this->versions,
            fn (VersionDifference $version): bool => $version->newTrophies !== []
                && ($version->missingTrophies !== [] || $this->unusedTrophies !== [])
        ));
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
}
