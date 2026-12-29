<?php

declare(strict_types=1);

use PSN100\PlayerStatus;
use PSN100\PlayerSummary;
use PSN100\PlayerSummaryService;
use PSN100\PlayerTimelineData;
use PSN100\PlayerTimelineEntry;
use PSN100\PlayerTimelinePage;
use PSN100\PlayerTimelineService;
use PSN100\PlayerTimelineView;

final class PlayerTimelinePageTest extends TestCase
{
    public function testPageLoadsTimelineForPublicPlayers(): void
    {
        $summary = new PlayerSummary(12, 4, 66.6, 20);
        $timelineData = $this->createTimelineData();
        $summaryService = $this->createSummaryService($summary);
        $timelineService = $this->createTimelineService($timelineData);

        $page = new PlayerTimelinePage($timelineService, $summaryService, 321, PlayerStatus::NORMAL);

        $this->assertSame($summary, $page->getPlayerSummary());
        $this->assertSame($timelineData, $page->getTimelineData());
        $this->assertTrue($page->shouldShowTimeline());
        $this->assertFalse($page->shouldShowFlaggedMessage());
        $this->assertFalse($page->shouldShowPrivateMessage());
        $this->assertSame([PlayerTimelineView::Games], $timelineService->getViews());

        $page = new PlayerTimelinePage($timelineService, $summaryService, 321, PlayerStatus::NORMAL, PlayerTimelineView::Groups);

        $this->assertSame(PlayerTimelineView::Groups, $page->getView());
        $this->assertSame([PlayerTimelineView::Games, PlayerTimelineView::Groups], $timelineService->getViews());
    }

    public function testPageSkipsTimelineForFlaggedAndPrivatePlayers(): void
    {
        $summary = new PlayerSummary(0, 0, null, 0);
        $timelineData = $this->createTimelineData();

        $flaggedService = $this->createTimelineService($timelineData);
        $flaggedPage = new PlayerTimelinePage(
            $flaggedService,
            $this->createSummaryService($summary),
            10,
            PlayerStatus::FLAGGED
        );

        $this->assertTrue($flaggedPage->shouldShowFlaggedMessage());
        $this->assertFalse($flaggedPage->shouldShowPrivateMessage());
        $this->assertFalse($flaggedPage->shouldShowTimeline());
        $this->assertSame(null, $flaggedPage->getTimelineData());
        $this->assertSame([], $flaggedService->getViews());

        $privateService = $this->createTimelineService($timelineData);
        $privatePage = new PlayerTimelinePage(
            $privateService,
            $this->createSummaryService($summary),
            11,
            PlayerStatus::PRIVATE_PROFILE
        );

        $this->assertFalse($privatePage->shouldShowFlaggedMessage());
        $this->assertTrue($privatePage->shouldShowPrivateMessage());
        $this->assertFalse($privatePage->shouldShowTimeline());
        $this->assertSame(null, $privatePage->getTimelineData());
        $this->assertSame([], $privateService->getViews());
    }

    private function createTimelineData(): PlayerTimelineData
    {
        $entry = PlayerTimelineEntry::fromRow([
            'game_id' => 50,
            'name' => 'Example Game',
            'progress' => 42,
            'first_trophy' => '2024-01-01',
            'last_trophy' => '2024-02-01',
        ]);

        return new PlayerTimelineData(
            new DateTimeImmutable('2024-01-01'),
            new DateTimeImmutable('2024-03-01'),
            [$entry]
        );
    }

    private function createSummaryService(PlayerSummary $summary): PlayerSummaryService
    {
        return new readonly class ($summary) extends PlayerSummaryService {
            private PlayerSummary $summary;

            public function __construct(PlayerSummary $summary)
            {
                $this->summary = $summary;
            }

            public function getSummary(int $accountId): PlayerSummary
            {
                return $this->summary;
            }
        };
    }

    private function createTimelineService(?PlayerTimelineData $timelineData): PlayerTimelineService
    {
        return new class ($timelineData) extends PlayerTimelineService {
            private ?PlayerTimelineData $timelineData;

            /** @var list<PlayerTimelineView> */
            private array $views = [];

            public function __construct(?PlayerTimelineData $timelineData)
            {
                $this->timelineData = $timelineData;
            }

            public function getTimelineData(
                int $accountId,
                PlayerTimelineView $view = PlayerTimelineView::Games
            ): ?PlayerTimelineData {
                $this->views[] = $view;

                return $this->timelineData;
            }

            /** @return list<PlayerTimelineView> */
            public function getViews(): array
            {
                return $this->views;
            }
        };
    }
}
