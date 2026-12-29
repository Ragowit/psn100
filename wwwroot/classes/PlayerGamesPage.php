<?php

declare(strict_types=1);

namespace PSN100;

class PlayerGamesPage
{
    private PlayerGamesFilter $requestedFilter;

    private ChangelogPaginator $paginator;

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
        $this->requestedFilter = $filter;

        $limit = $filter->getLimit();
        $shouldLoadGames = $this->shouldLoadPlayerGames($playerStatus);
        $totalGames = 0;

        if ($shouldLoadGames) {
            $totalGames = $service->countPlayerGames($accountId, $filter);
        }

        $this->paginator = new ChangelogPaginator($filter->getPage(), $totalGames, $limit);

        if ($shouldLoadGames && $totalGames > 0) {
            $resolvedFilter = $this->createFilterForPage($this->paginator->getCurrentPage());
            $this->games = $service->getPlayerGames($accountId, $resolvedFilter);
        } else {
            $this->games = [];
        }
    }

    /**
     * @return PlayerGame[]
     */
    public function getGames(): array
    {
        return $this->games;
    }

    public function getTotalGames(): int
    {
        return $this->paginator->getTotalCount();
    }

    public function getRangeStart(): int
    {
        return $this->paginator->getRangeStart();
    }

    public function getRangeEnd(): int
    {
        return $this->paginator->getRangeEnd();
    }

    public function getCurrentPage(): int
    {
        return $this->paginator->getCurrentPage();
    }

    public function getLastPage(): int
    {
        return $this->paginator->getLastPageNumber();
    }

    /**
     * @return array<string, int|string>
     */
    public function getPageQueryParameters(int $page): array
    {
        return $this->requestedFilter->withPage($page);
    }

    private function shouldLoadPlayerGames(PlayerStatus $playerStatus): bool
    {
        return !$playerStatus->isRestricted();
    }

    private function createFilterForPage(int $page): PlayerGamesFilter
    {
        if ($this->requestedFilter->getPage() === $page) {
            return $this->requestedFilter;
        }

        return $this->requestedFilter->withPageNumber($page);
    }
}
