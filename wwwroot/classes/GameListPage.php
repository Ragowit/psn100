<?php

declare(strict_types=1);

namespace PSN100;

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

    /**
     * @return array<string, string>
     */
    public function getPageQueryParameters(int $page): array
    {
        $parameters = $this->paginationParameters;
        $parameters['page'] = (string) $page;

        return $parameters;
    }

    private function normalizePageNumber(int $requestedPage, int $totalPages): int
    {
        $maximumPage = $totalPages > 0 ? $totalPages : 1;

        return min(max($requestedPage, 1), $maximumPage);
    }
}
