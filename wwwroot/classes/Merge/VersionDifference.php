<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * What a version of a merged game has, and lacks, compared with the others.
 */
final readonly class VersionDifference
{
    /**
     * @param list<int> $newTrophies the ids of its trophies that the merged game lacks
     * @param list<int> $missingTrophies the ids of the merged game's trophies that another version has, but not this
     * @param bool $lacksNewTrophies whether another version has more trophies that the merged game lacks
     * @param list<int> $doubledTrophies the ids of its trophies that are connected to the same one as another of them
     */
    public function __construct(
        public array $newTrophies,
        public array $missingTrophies,
        public bool $lacksNewTrophies,
        public array $doubledTrophies,
    ) {
    }
}
