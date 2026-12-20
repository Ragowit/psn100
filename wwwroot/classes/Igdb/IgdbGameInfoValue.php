<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * One genre, company, series or similar value shown in a game's IGDB box.
 */
final readonly class IgdbGameInfoValue
{
    public function __construct(
        public int $id,
        public string $name,
    ) {
    }
}
