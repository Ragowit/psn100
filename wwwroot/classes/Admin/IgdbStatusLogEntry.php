<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;

/**
 * One IGDB line from the log table.
 */
final readonly class IgdbStatusLogEntry
{
    public function __construct(
        public int $id,
        public DateTimeImmutable $time,
        public string $message,
    ) {
    }
}
