<?php

declare(strict_types=1);

namespace PSN100;

final readonly class ChangelogPaginator
{
    private int $currentPage;
    private int $totalCount;
    private int $limit;
    private int $totalPages;

    public function __construct(int $requestedPage, int $totalCount, int $limit)
    {
        $normalizedTotalCount = max($totalCount, 0);
        $normalizedLimit = max($limit, 1);
        $computedTotalPages = intdiv($normalizedTotalCount, $normalizedLimit)
            + (int) ($normalizedTotalCount % $normalizedLimit !== 0);

        $this->totalCount = $normalizedTotalCount;
        $this->limit = $normalizedLimit;
        $this->totalPages = $computedTotalPages;
        $this->currentPage = $computedTotalPages > 0
            ? min(max($requestedPage, 1), $computedTotalPages)
            : 1;
    }

    public function getCurrentPage(): int
    {
        return $this->currentPage;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function getOffset(): int
    {
        return ($this->currentPage - 1) * $this->limit;
    }

    public function getTotalCount(): int
    {
        return $this->totalCount;
    }

    public function getTotalPages(): int
    {
        return $this->totalPages;
    }

    public function hasResults(): bool
    {
        return $this->totalCount > 0;
    }

    public function getRangeStart(): int
    {
        return $this->hasResults() ? $this->getOffset() + 1 : 0;
    }

    public function getRangeEnd(): int
    {
        if (!$this->hasResults()) {
            return 0;
        }

        $offset = $this->getOffset();

        return $offset + min($this->limit, $this->totalCount - $offset);
    }

    public function hasPreviousPage(): bool
    {
        return $this->currentPage > 1;
    }

    public function hasNextPage(): bool
    {
        return $this->currentPage < $this->getLastPageNumber();
    }

    public function getPreviousPage(): int
    {
        return max($this->currentPage - 1, 1);
    }

    public function getNextPage(): int
    {
        return $this->hasNextPage() ? $this->currentPage + 1 : $this->currentPage;
    }

    public function getLastPageNumber(): int
    {
        return max($this->totalPages, 1);
    }
}
