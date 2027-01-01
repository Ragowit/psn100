<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\GameAvailabilityStatus;
use PSN100\TrophyCounts;

/**
 * A merged game whose versions don't have the same trophies.
 */
final readonly class MergeDifference
{
    /**
     * @param array<array-key, list<string>> $unusedTrophies the names of the trophies that no version has, by the name
     *     of their group
     * @param array<array-key, list<string>> $duplicateTrophies the same for the trophies that it has twice
     * @param list<MergeDifferenceVersion> $versions
     */
    public function __construct(
        public int $gameId,
        public string $name,
        public string $platform,
        public GameAvailabilityStatus $status,
        public TrophyCounts $trophies,
        public int $owners,
        public array $unusedTrophies,
        public array $duplicateTrophies,
        public ?MergeDifferenceStep $step,
        public array $versions,
    ) {
    }
}
