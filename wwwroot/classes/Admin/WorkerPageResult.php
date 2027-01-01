<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class WorkerPageResult
{
    /**
     * @param list<Worker> $workers
     * @param array<string, WorkerPageSortLink> $sortLinks by the value of the field
     */
    public function __construct(
        private array $workers,
        private ?string $successMessage,
        private ?string $errorMessage,
        private array $sortLinks,
    ) {
    }

    /**
     * @return list<Worker>
     */
    public function getWorkers(): array
    {
        return $this->workers;
    }

    public function getSuccessMessage(): ?string
    {
        return $this->successMessage;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getSortLink(WorkerSortField $field): ?WorkerPageSortLink
    {
        return $this->sortLinks[$field->value] ?? null;
    }
}
