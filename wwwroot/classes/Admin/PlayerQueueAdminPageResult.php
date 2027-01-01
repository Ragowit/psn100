<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class PlayerQueueAdminPageResult
{
    /**
     * @param list<PlayerQueueEntry> $entries
     */
    public function __construct(
        public array $entries,
        public PlayerQueueSummary $summary,
        public ?AdminNotice $notice,
    ) {
    }

    /**
     * True when the queue holds more entries than the page lists.
     */
    public function isTruncated(): bool
    {
        return count($this->entries) < $this->summary->getTotalEntries();
    }
}
