<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PlayerLeaderboardPage
{
    private ChangelogPaginator $paginator;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $players;

    public function __construct(
        PlayerLeaderboardDataProvider $service,
        private PlayerLeaderboardFilter $requestedFilter,
    ) {
        if ($this->requestedFilter->getPage() === 1 && $service instanceof AbstractPlayerLeaderboardService) {
            $result = $service->getPlayersWithTotal($this->requestedFilter, $service->getPageSize());
            $totalPlayers = $result->totalPlayers ?? $service->countPlayers($this->requestedFilter);
            $this->paginator = new ChangelogPaginator(
                1,
                $totalPlayers,
                $service->getPageSize()
            );
            $this->players = $result->players;
        } else {
            $totalPlayers = $service->countPlayers($this->requestedFilter);
            $this->paginator = new ChangelogPaginator(
                $this->requestedFilter->getPage(),
                $totalPlayers,
                $service->getPageSize()
            );

            $resolvedFilter = $this->createFilterForPage($this->paginator->getCurrentPage());
            $this->players = $service->getPlayers(
                $resolvedFilter,
                $this->paginator->getLimit()
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPlayers(): array
    {
        return $this->players;
    }

    public function getTotalPlayers(): int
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

    /**
     * @return array<string, string>
     */
    public function getFilterParameters(): array
    {
        return $this->requestedFilter->getFilterParameters();
    }

    private function createFilterForPage(int $page): PlayerLeaderboardFilter
    {
        if ($this->requestedFilter->getPage() === $page) {
            return $this->requestedFilter;
        }

        return $this->requestedFilter->withPageNumber($page);
    }
}
