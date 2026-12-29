<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameListPage
{
    private GameListFilter $filter;

    private Paginator $paginator;

    /**
     * @var GameListItem[]
     */
    private array $games;

    public function __construct(GameListService $gameListService, GameListFilter $filter)
    {
        $this->filter = $filter->withPlayer($gameListService->resolvePlayer($filter->getPlayer()));
        $totalGames = $gameListService->countGames($this->filter);
        $this->paginator = new Paginator($this->filter->getPage(), $totalGames, GameListService::PAGE_SIZE);
        $this->games = $totalGames === 0 ? [] : $gameListService->getGames($this->filter, $this->paginator);
    }

    public function getFilter(): GameListFilter
    {
        return $this->filter;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }

    /**
     * @return GameListItem[]
     */
    public function getGames(): array
    {
        return $this->games;
    }
}
