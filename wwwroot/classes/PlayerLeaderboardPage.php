<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PlayerLeaderboardPage
{
    private Paginator $paginator;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $players;

    public function __construct(
        PlayerLeaderboardDataProvider $service,
        private PlayerLeaderboardFilter $requestedFilter,
    ) {
        $this->paginator = new Paginator(
            $this->requestedFilter->getPage(),
            $service->countPlayers($this->requestedFilter),
            $service->getPageSize()
        );
        $this->players = $service->getPlayers($this->requestedFilter, $this->paginator);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPlayers(): array
    {
        return $this->players;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }

    /**
     * @return array<string, string>
     */
    public function getFilterParameters(): array
    {
        return $this->requestedFilter->getFilterParameters();
    }
}
