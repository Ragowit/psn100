<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\SplitOutcome;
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
     * @param array<array-key, list<string>> $doubledTrophies The same for those that are connected to the same trophy
     *     as another one. One of them may be a missing trophy.
     * @param bool $lacksNewTrophies whether another version has more trophies that the merged game lacks
     * @param DateTimeImmutable|null $changedAt when Sony's list was found to be new or different
     * @param DateTimeImmutable|null $verifiedAt when the list was compared with Sony's, if it is known
     * @param MergeMethod|null $mergeMethod what finds the missing trophies, when the version certainly has them
     * @param SplitOutcome|null $splitOutcome which list is the worse one, if the version is taken out. Null when a
     *     person has to decide.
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
        public array $doubledTrophies,
        public bool $lacksNewTrophies,
        public ?DateTimeImmutable $changedAt,
        public ?DateTimeImmutable $verifiedAt,
        public ?MergeDifferenceStep $step,
        public ?MergeMethod $mergeMethod,
        public ?SplitOutcome $splitOutcome,
    ) {
    }
}
