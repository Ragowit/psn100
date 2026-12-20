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
    ) {
    }
}
