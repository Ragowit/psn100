<?php

declare(strict_types=1);

namespace PSN100;

final readonly class HomepagePage
{
    private const string DEFAULT_TITLE = 'PSN 100% ~ PlayStation Leaderboards & Trophies';

    public function __construct(
        private HomepageContentService $contentService,
        private string $title = self::DEFAULT_TITLE,
        private ?int $newGamesLimit = null,
        private ?int $newDlcsLimit = null,
        private ?int $popularGamesLimit = null,
        private ?HomepagePopularGamesFilter $popularGamesFilter = null,
    ) {
    }

    #[\NoDiscard]
    public function withPopularGamesFilter(HomepagePopularGamesFilter $filter): self
    {
        return clone($this, ['popularGamesFilter' => $filter]);
    }

    #[\NoDiscard]
    public function buildViewModel(): HomepageViewModel
    {
        $newGames = $this->newGamesLimit === null
            ? $this->contentService->getNewGames()
            : $this->contentService->getNewGames($this->newGamesLimit);

        $newDlcs = $this->newDlcsLimit === null
            ? $this->contentService->getNewDlcs()
            : $this->contentService->getNewDlcs($this->newDlcsLimit);

        $popularGamesFilter = $this->popularGamesFilter ?? HomepagePopularGamesFilter::fromArray([]);

        $popularGames = $this->popularGamesLimit === null
            ? $this->contentService->getPopularGames(filter: $popularGamesFilter)
            : $this->contentService->getPopularGames($this->popularGamesLimit, $popularGamesFilter);

        return new HomepageViewModel($this->title, $newGames, $newDlcs, $popularGames, $popularGamesFilter);
    }
}
