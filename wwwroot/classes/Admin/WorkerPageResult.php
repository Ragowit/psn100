<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class WorkerPageResult
{
    /**
     * @var list<Worker>
     */
    private array $workers;

    /**
     * @param list<Worker> $workers
     * @param array<string, WorkerPageSortLink> $sortLinks
     */
    public function __construct(
        array $workers,
        private ?string $successMessage,
        private ?string $errorMessage,
        private array $sortLinks,
        private WorkerSortField $sortField,
        private WorkerSortDirection $sortDirection,
    ) {
        $this->workers = array_values($workers);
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

    /**
     * @return array<string, WorkerPageSortLink>
     */
    public function getSortLinks(): array
    {
        return $this->sortLinks;
    }

    public function getSortLink(WorkerSortField|string $field): ?WorkerPageSortLink
    {
        $key = $field instanceof WorkerSortField ? $field->value : $field;

        return $this->sortLinks[$key] ?? null;
    }

    public function getSortField(): WorkerSortField
    {
        return $this->sortField;
    }

    public function getSortDirection(): WorkerSortDirection
    {
        return $this->sortDirection;
    }
}
