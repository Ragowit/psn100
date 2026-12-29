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
        private array $entries,
        private Paginator $paginator,
        private ?string $successMessage,
        private ?string $errorMessage,
    ) {
    }

    /**
     * @return list<LogEntry>
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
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
