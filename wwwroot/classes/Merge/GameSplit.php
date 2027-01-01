<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * What happened to a merged game when a version was taken out of it.
 */
final readonly class GameSplit
{
    /**
     * @param int $mergedGameId the game that the version was taken out of
     * @param int|null $lastVersionId the only other version, when the merged game was deleted
     * @param list<string> $deletedTrophies the names of the trophies that the merged game only had from the version
     */
    public function __construct(
        public int $mergedGameId,
        public ?int $lastVersionId = null,
        public array $deletedTrophies = [],
    ) {
    }

    /**
     * @return int the game that stands for the other versions now
     */
    public function othersId(): int
    {
        return $this->lastVersionId ?? $this->mergedGameId;
    }
}
