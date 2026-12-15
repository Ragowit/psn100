<?php

declare(strict_types=1);

require_once __DIR__ . '/GameListService.php';
require_once __DIR__ . '/GameListFilter.php';

final readonly class GameListPage
{
    private GameListFilter $filter;

    private int $limit;

    private int $offset;

    private int $totalGames;

    private int $totalPages;

    /**
     * @var GameListItem[]
     */
    private array $games;

    /**
     * @var array<string, string>
     */
    private array $paginationParameters;

    public function __construct(
        private GameListService $gameListService,
        GameListFilter $filter,
    ) {
        $resolvedFilter = $filter->withPlayer($gameListService->resolvePlayer($filter->getPlayer()));
        $this->limit = $this->gameListService->getLimit();

        $result = $this->gameListService->getGamesPage($resolvedFilter);
        $this->totalGames = $result->totalGames;
        $this->totalPages = $this->totalGames > 0
            ? (int) ceil($this->totalGames / $this->limit)
            : 0;

        $clampedPage = $this->normalizePageNumber($resolvedFilter->getPage(), $this->totalPages);
        $needsRefetch = $clampedPage !== $resolvedFilter->getPage();
        $this->filter = $resolvedFilter->withPage($clampedPage);

        if ($needsRefetch) {
            $result = $this->gameListService->getGamesPage($this->filter);
        }

        $this->offset = $this->gameListService->getOffset($this->filter);
        $this->games = $result->games;
        $this->paginationParameters = $this->filter->getQueryParametersForPagination();
    }

    public function getFilter(): GameListFilter
    {
        return $this->filter;
    }

    /**
     * @return GameListItem[]
     */
    public function getGames(): array
    {
        return $this->games;
    }

    public function getPlayerName(): ?string
    {
        return $this->filter->getPlayer();
    }

    public function getTotalGames(): int
    {
        return $this->totalGames;
    }

    public function getRangeStart(): int
    {
        return $this->totalGames === 0 ? 0 : $this->offset + 1;
    }

    public function getRangeEnd(): int
    {
        return min($this->offset + $this->limit, $this->totalGames);
    }

    public function getCurrentPage(): int
    {
        return $this->filter->getPage();
    }

    public function getLastPage(): int
    {
        return $this->totalPages > 0 ? $this->totalPages : 1;
    }

    public function hasPreviousPage(): bool
    {
        return $this->getCurrentPage() > 1;
    }

    public function getPreviousPage(): int
    {
        return max(1, $this->getCurrentPage() - 1);
    }

    /**
     * @return int[]
     */
    public function getPreviousPages(): array
    {
        $pages = [];

        for ($i = 2; $i >= 1; $i--) {
            $candidate = $this->getCurrentPage() - $i;

            if ($candidate > 0) {
                $pages[] = $candidate;
            }
        }

        return $pages;
    }

    public function hasNextPage(): bool
    {
        return $this->totalPages > 0 && $this->getCurrentPage() < $this->getLastPage();
    }

    public function getNextPage(): int
    {
        return min($this->getCurrentPage() + 1, $this->getLastPage());
    }

    /**
     * @return int[]
     */
    public function getNextPages(): array
    {
        $pages = [];

        if ($this->totalPages === 0) {
            return $pages;
        }

        for ($i = 1; $i <= 2; $i++) {
            $candidate = $this->getCurrentPage() + $i;

            if ($candidate <= $this->getLastPage()) {
                $pages[] = $candidate;
            }
        }

        return $pages;
    }

    public function shouldShowFirstPage(): bool
    {
        return $this->totalPages > 0 && $this->getCurrentPage() > 3;
    }

    public function shouldShowLeadingEllipsis(): bool
    {
        return $this->shouldShowFirstPage();
    }

    public function shouldShowLastPage(): bool
    {
        return $this->totalPages > 0 && $this->getCurrentPage() < $this->getLastPage() - 2;
    }

    public function shouldShowTrailingEllipsis(): bool
    {
        return $this->shouldShowLastPage();
    }

    public function getFirstPage(): int
    {
        return 1;
    }

    /**
     * @return array<string, string>
     */
    public function getPaginationParameters(): array
    {
        return $this->paginationParameters;
    }

    /**
     * @return array<string, string>
     */
    public function getPageQueryParameters(int $page): array
    {
        $parameters = $this->paginationParameters;
        $parameters['page'] = (string) $page;

        return $parameters;
    }

    /**
     * @return array<string, string>
     */
    public function getCurrentPageParameters(): array
    {
        return $this->getPageQueryParameters($this->getCurrentPage());
    }

    /**
     * @return array<string, string>
     */
    public function getLastPageParameters(): array
    {
        return $this->getPageQueryParameters($this->getLastPage());
    }

    private function normalizePageNumber(int $requestedPage, int $totalPages): int
    {
        $maximumPage = $totalPages > 0 ? $totalPages : 1;

        return min(max($requestedPage, 1), $maximumPage);
    }
}
