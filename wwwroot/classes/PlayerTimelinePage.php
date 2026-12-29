<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PlayerTimelinePage
{
    private PlayerSummary $playerSummary;

    private ?PlayerTimelineData $timelineData;

    public function __construct(
        PlayerTimelineService $timelineService,
        PlayerSummaryService $summaryService,
        int $accountId,
        private PlayerStatus $playerStatus,
        private PlayerTimelineView $view = PlayerTimelineView::Games,
    ) {
        $this->playerSummary = $summaryService->getSummary($accountId);
        $this->timelineData = $this->shouldLoadTimeline()
            ? $timelineService->getTimelineData($accountId, $view)
            : null;
    }

    public function getPlayerSummary(): PlayerSummary
    {
        return $this->playerSummary;
    }

    public function getView(): PlayerTimelineView
    {
        return $this->view;
    }

    public function getTimelineData(): ?PlayerTimelineData
    {
        return $this->timelineData;
    }

    public function shouldShowFlaggedMessage(): bool
    {
        return $this->playerStatus->isFlagged();
    }

    public function shouldShowPrivateMessage(): bool
    {
        return $this->playerStatus->isPrivateProfile();
    }

    public function shouldShowTimeline(): bool
    {
        return !$this->shouldShowFlaggedMessage() && !$this->shouldShowPrivateMessage();
    }

    private function shouldLoadTimeline(): bool
    {
        return $this->shouldShowTimeline();
    }
}
