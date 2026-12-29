<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class PlayerTimelinePageContext
{
    private PlayerNavigation $playerNavigation;

    private string $title;

    /**
     * @param array<string, mixed> $playerData
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromGlobals(
        PDO $database,
        array $playerData,
        int $accountId,
        array $queryParameters
    ): self {
        $playerStatus = self::extractPlayerStatus($playerData);

        $timelineService = new PlayerTimelineService($database);
        $summaryService = new PlayerSummaryService($database);

        $playerTimelinePage = new PlayerTimelinePage(
            $timelineService,
            $summaryService,
            $accountId,
            $playerStatus,
            PlayerTimelineView::fromMixed($queryParameters['show'] ?? null)
        );

        return self::fromComponents(
            $playerTimelinePage,
            $playerTimelinePage->getPlayerSummary(),
            self::extractOnlineId($playerData)
        );
    }

    #[\NoDiscard]
    public static function fromComponents(
        PlayerTimelinePage $playerTimelinePage,
        PlayerSummary $playerSummary,
        string $playerOnlineId
    ): self {
        return new self(
            $playerTimelinePage,
            $playerSummary,
            $playerOnlineId
        );
    }

    private function __construct(
        private PlayerTimelinePage $playerTimelinePage,
        private PlayerSummary $playerSummary,
        string $playerOnlineId,
    ) {
        $this->playerNavigation = PlayerNavigation::forSection($playerOnlineId, PlayerNavigationSection::TIMELINE);
        $this->title = sprintf("%s's Timeline ~ PSN 100%%", $playerOnlineId);
    }

    public function getPlayerTimelinePage(): PlayerTimelinePage
    {
        return $this->playerTimelinePage;
    }

    public function getPlayerSummary(): PlayerSummary
    {
        return $this->playerSummary;
    }

    public function getPlayerNavigation(): PlayerNavigation
    {
        return $this->playerNavigation;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function shouldShowFlaggedMessage(): bool
    {
        return $this->playerTimelinePage->shouldShowFlaggedMessage();
    }

    public function shouldShowPrivateMessage(): bool
    {
        return $this->playerTimelinePage->shouldShowPrivateMessage();
    }

    public function shouldShowTimeline(): bool
    {
        return $this->playerTimelinePage->shouldShowTimeline();
    }

    public function getView(): PlayerTimelineView
    {
        return $this->playerTimelinePage->getView();
    }

    public function getTimelineData(): ?PlayerTimelineData
    {
        return $this->playerTimelinePage->getTimelineData();
    }

    /**
     * @param array<string, mixed> $playerData
     */
    private static function extractOnlineId(array $playerData): string
    {
        return (string) ($playerData['online_id'] ?? '');
    }

    /**
     * @param array<string, mixed> $playerData
     */
    private static function extractPlayerStatus(array $playerData): PlayerStatus
    {
        return PlayerStatus::fromValue((int) ($playerData['status'] ?? PlayerStatus::NORMAL->value));
    }
}
