<?php

declare(strict_types=1);

namespace PSN100;

final readonly class TrophyPage
{
    /**
     * @param list<TrophyAchiever> $firstAchievers
     * @param list<TrophyAchiever> $latestAchievers
     */
    private function __construct(
        private Trophy $trophy,
        private PlayerTrophy $playerTrophy,
        private array $firstAchievers,
        private array $latestAchievers,
        private ?string $playerOnlineId,
        private PageMetaData $metaData,
        private string $pageTitle,
    ) {
    }

    #[\NoDiscard]
    public static function create(
        TrophyService $trophyService,
        int $trophyId,
        ?string $player
    ): self {
        $trophy = $trophyService->getTrophyById($trophyId);
        if ($trophy === null) {
            throw new TrophyNotFoundException('Trophy not found.');
        }

        $metaData = (new PageMetaData())
            ->withTitle($trophy->name . ' Trophy')
            ->withDescription($trophy->detail)
            ->withImage($trophy->getIconPath())
            ->withUrl($trophy->getPath());

        $pageTitle = $trophy->name . ' Trophy ~ PSN 100%';
        $playerOnlineId = null;
        $playerTrophy = new PlayerTrophy($trophy);

        $player = self::sanitizePlayer($player);
        if ($player !== null) {
            $playerAccountId = $trophyService->getPlayerAccountId($player);

            if ($playerAccountId === null) {
                throw new TrophyPlayerNotFoundException((string) $trophy->id, $trophy->name);
            }

            $playerOnlineId = $player;
            $playerTrophy = $trophyService->getPlayerTrophy($playerAccountId, $trophy);
        }

        $firstAchievers = $trophyService->getFirstAchievers($trophy->id);
        $latestAchievers = $trophyService->getLatestAchievers($trophy->id);

        return new self(
            $trophy,
            $playerTrophy,
            $firstAchievers,
            $latestAchievers,
            $playerOnlineId,
            $metaData,
            $pageTitle
        );
    }

    public function getTrophy(): Trophy
    {
        return $this->trophy;
    }

    public function getPlayerTrophy(): PlayerTrophy
    {
        return $this->playerTrophy;
    }

    /**
     * @return list<TrophyAchiever>
     */
    public function getFirstAchievers(): array
    {
        return $this->firstAchievers;
    }

    /**
     * @return list<TrophyAchiever>
     */
    public function getLatestAchievers(): array
    {
        return $this->latestAchievers;
    }

    public function getPlayerOnlineId(): ?string
    {
        return $this->playerOnlineId;
    }

    public function getMetaData(): PageMetaData
    {
        return $this->metaData;
    }

    public function getPageTitle(): string
    {
        return $this->pageTitle;
    }

    private static function sanitizePlayer(?string $player): ?string
    {
        if ($player === null) {
            return null;
        }

        $player = trim($player);

        return $player === '' ? null : $player;
    }
}
