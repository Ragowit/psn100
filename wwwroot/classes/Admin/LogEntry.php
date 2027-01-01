<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;

final readonly class LogEntry
{
    public function __construct(
        public int $id,
        public DateTimeImmutable $time,
        public string $messageHtml,
    ) {
    }
}
