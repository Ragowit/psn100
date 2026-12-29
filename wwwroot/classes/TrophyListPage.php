<?php

declare(strict_types=1);

namespace PSN100;

final readonly class TrophyListPage
{
    private Paginator $paginator;

    /**
     * @var list<PlayerTrophy>
     */
    private array $trophies;

    public function __construct(TrophyListService $service, int $requestedPage)
    {
        $this->paginator = new Paginator($requestedPage, $service->countTrophies(), TrophyListService::PAGE_SIZE);
        $this->trophies = $service->getTrophies($this->paginator);
    }

    /**
     * @return list<PlayerTrophy>
     */
    public function getTrophies(): array
    {
        return $this->trophies;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }
}
