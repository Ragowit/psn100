<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Paginator;

final readonly class LogPageResult
{
    /**
     * @param list<LogEntry> $entries
     */
    public function __construct(
        public array $entries,
        public Paginator $paginator,
        public ?AdminNotice $notice,
    ) {
    }
}
