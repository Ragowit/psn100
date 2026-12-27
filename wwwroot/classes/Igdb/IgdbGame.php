<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;

/**
 * One IGDB game as fetched from the API, ready to be stored.
 */
final readonly class IgdbGame
{
    /**
     * @param list<IgdbGameRelation> $relations
     * @param array<int, DateTimeImmutable> $releaseDates earliest release per IGDB platform id
     * @param ?string $playStationStoreUrl normalized by IgdbStoreLink
     * @param bool $isBundle IGDB game type "Bundle" (a collection of other games)
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $url,
        public ?DateTimeImmutable $firstReleaseDate,
        public DateTimeImmutable $updatedAt,
        public array $relations,
        public array $releaseDates,
        public ?string $playStationStoreUrl = null,
        public bool $isBundle = false,
    ) {
    }

    #[\NoDiscard]
    public function withFirstReleaseDate(?DateTimeImmutable $firstReleaseDate): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->url,
            $firstReleaseDate,
            $this->updatedAt,
            $this->relations,
            $this->releaseDates,
            $this->playStationStoreUrl,
            $this->isBundle,
        );
    }
}
