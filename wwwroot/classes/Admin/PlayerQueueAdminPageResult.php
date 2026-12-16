<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class PlayerQueueAdminPageResult
{
    /**
     * @param list<PlayerQueueEntry> $entries
     */
    public function __construct(
        private array $entries,
        private PlayerQueueSummary $summary,
        private ?string $successMessage,
        private ?string $errorMessage,
    ) {
    }

    /**
     * @return list<PlayerQueueEntry>
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    public function getSummary(): PlayerQueueSummary
    {
        return $this->summary;
    }

    /**
     * True when the queue holds more entries than the page lists.
     */
    public function isTruncated(): bool
    {
        return count($this->entries) < $this->summary->getTotalEntries();
    }

    public function getSuccessMessage(): ?string
    {
        return $this->successMessage;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }
}
