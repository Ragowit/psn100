<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;

final readonly class IgdbPlatformReleaseDate
{
    public function __construct(
        public string $platform,
        public DateTimeImmutable $date,
    ) {
    }
}
