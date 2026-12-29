<?php

declare(strict_types=1);

namespace PSN100;

readonly class PlayerGamesPage
{
    private Paginator $paginator;

    /**
     * @var PlayerGame[]
     */
    private array $games;

    public function __construct(
        PlayerGamesService $service,
        PlayerGamesFilter $filter,
        int $accountId,
        PlayerStatus $playerStatus
    ) {
        $totalGames = $playerStatus->isRestricted() ? 0 : $service->countPlayerGames($accountId, $filter);
        $this->paginator = new Paginator($filter->getPage(), $totalGames, PlayerGamesService::PAGE_SIZE);
        $this->games = $totalGames === 0 ? [] : $service->getPlayerGames($accountId, $filter, $this->paginator);
    }

    /**
     * @return PlayerGame[]
     */
    public function getGames(): array
    {
        return $this->games;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }
}
