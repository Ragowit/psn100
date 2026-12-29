<?php

declare(strict_types=1);

namespace PSN100;

readonly class PlayerAdvisorPage
{
    private Paginator $paginator;

    /**
     * @var PlayerAdvisableTrophy[]
     */
    private array $advisableTrophies;

    public function __construct(
        PlayerAdvisorService $service,
        PlayerAdvisorFilter $filter,
        int $accountId,
        PlayerStatus $playerStatus,
    ) {
        $totalTrophies = $playerStatus->isRestricted() ? 0 : $service->countAdvisableTrophies($accountId, $filter);
        $this->paginator = new Paginator($filter->getPage(), $totalTrophies, PlayerAdvisorService::PAGE_SIZE);
        $this->advisableTrophies = $totalTrophies === 0
            ? []
            : $service->getAdvisableTrophies($accountId, $filter, $this->paginator);
    }

    /**
     * @return PlayerAdvisableTrophy[]
     */
    public function getAdvisableTrophies(): array
    {
        return $this->advisableTrophies;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }
}
