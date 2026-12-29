<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Which rows of a list a page shows. A page outside the list becomes its first or its last page.
 */
final readonly class Paginator
{
    private int $currentPage;

    private int $lastPage;

    private int $totalCount;

    private int $limit;

    public function __construct(int $requestedPage, int $totalCount, int $limit)
    {
        $this->totalCount = max($totalCount, 0);
        $this->limit = max($limit, 1);

        // Adding the limit before the division could overflow.
        $pages = intdiv($this->totalCount, $this->limit) + (int) ($this->totalCount % $this->limit !== 0);
        $this->lastPage = max($pages, 1);
        $this->currentPage = min(max($requestedPage, 1), $this->lastPage);
    }

    public function getCurrentPage(): int
    {
        return $this->currentPage;
    }

    /**
     * A list without rows has one page as well.
     */
    public function getLastPage(): int
    {
        return $this->lastPage;
    }

    public function getTotalCount(): int
    {
        return $this->totalCount;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function getOffset(): int
    {
        return ($this->currentPage - 1) * $this->limit;
    }

    public function getRangeStart(): int
    {
        return $this->totalCount === 0 ? 0 : $this->getOffset() + 1;
    }

    public function getRangeEnd(): int
    {
        $offset = $this->getOffset();

        return $offset + min($this->limit, $this->totalCount - $offset);
    }
}
