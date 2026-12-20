<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;

/**
 * IGDB data shown on a game page.
 */
final readonly class IgdbGameInfo
{
    /**
     * @param list<IgdbPlatformReleaseDate> $platformReleaseDates dates for the list's platforms that differ
     *        from the first release
     * @param list<IgdbGameInfoGroup> $groups non-empty groups in display order
     * @param ?string $playStationStoreUrl a store.playstation.com page, see IgdbStoreLink
     */
    public function __construct(
        public string $name,
        public string $url,
        public ?DateTimeImmutable $firstReleaseDate,
        public array $platformReleaseDates,
        public array $groups,
        public ?string $playStationStoreUrl = null,
    ) {
    }
}
