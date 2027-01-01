<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PSN100\Merge\MergeMethod;
use PSN100\TrophyCounts;

/**
 * A version of a merged game whose versions don't have the same trophies.
 */
final readonly class MergeDifferenceVersion
{
    /**
     * @param array<array-key, list<string>> $newTrophies the names of the trophies that the merged game lacks, by the
     *     name of their group
     * @param array<array-key, list<string>> $missingTrophies the same for those that another version has, but not this
     * @param bool $lacksNewTrophies whether another version has more trophies that the merged game lacks
     * @param DateTimeImmutable|null $changedAt when Sony's list was found to be new or different
     * @param DateTimeImmutable|null $verifiedAt when the list was compared with Sony's, if it is known
     * @param MergeMethod|null $mergeMethod what finds the new trophies in the merged game, when they are there
     */
    public function __construct(
        public int $gameId,
        public string $name,
        public string $platform,
        public ?string $region,
        public TrophyCounts $trophies,
        public int $owners,
        public array $newTrophies,
        public array $missingTrophies,
        public bool $lacksNewTrophies,
        public ?DateTimeImmutable $changedAt,
        public ?DateTimeImmutable $verifiedAt,
        public ?MergeDifferenceStep $step,
        public ?MergeMethod $mergeMethod,
    ) {
    }
}
