<?php

declare(strict_types=1);

namespace PSN100;

final readonly class TrophyListPage
{
    private ChangelogPaginator $paginator;

    /**
     * @var TrophyListItem[]
     */
    private array $trophies;

    public function __construct(
        TrophyListService $service,
        private TrophyListFilter $filter,
    ) {
        $totalTrophies = $service->countTrophies();
        $this->paginator = new ChangelogPaginator(
            $filter->getPage(),
            $totalTrophies,
            TrophyListService::PAGE_SIZE
        );

        $this->trophies = $service->getTrophies(
            $this->paginator->getOffset(),
            $this->paginator->getLimit()
        );
    }

    /**
     * @return TrophyListItem[]
     */
    public function getTrophies(): array
    {
        return $this->trophies;
    }

    public function getRangeStart(): int
    {
        return $this->paginator->getRangeStart();
    }

    public function getRangeEnd(): int
    {
        return $this->paginator->getRangeEnd();
    }

    public function getTotalCount(): int
    {
        return $this->paginator->getTotalCount();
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
     * @return array<string, int>
     */
    public function getPageQueryParameters(int $page): array
    {
        return $this->filter->withPage($page);
    }
}
