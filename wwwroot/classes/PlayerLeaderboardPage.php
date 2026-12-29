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
        $this->paginator = new ChangelogPaginator(
            $this->requestedFilter->getPage(),
            $service->countPlayers($this->requestedFilter),
            $service->getPageSize()
        );
        $this->players = $service->getPlayers(
            $this->requestedFilter->withPageNumber($this->paginator->getCurrentPage()),
            $this->paginator->getLimit()
        );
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
}
