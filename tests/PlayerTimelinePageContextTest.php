<?php

declare(strict_types=1);

use PSN100\PlayerNavigationLink;
use PSN100\PlayerStatus;
use PSN100\PlayerSummary;
use PSN100\PlayerSummaryService;
use PSN100\PlayerTimelineData;
use PSN100\PlayerTimelineEntry;
use PSN100\PlayerTimelinePage;
use PSN100\PlayerTimelinePageContext;
use PSN100\PlayerTimelineService;
use PSN100\PlayerTimelineView;
use PSN100\Utility;

final class PlayerTimelinePageContextTest extends TestCase
{
    public function testContextAggregatesDependencies(): void
    {
        $summary = new PlayerSummary(8, 2, 55.5, 30);
        $timelineData = $this->createTimelineData();
        $page = $this->createPage($summary, $timelineData, PlayerStatus::NORMAL);

        $context = PlayerTimelinePageContext::fromComponents(
            $page,
            $summary,
            'ExampleUser',
            123,
            PlayerStatus::NORMAL
        );

        $this->assertSame($page, $context->getPlayerTimelinePage());
        $this->assertSame($summary, $context->getPlayerSummary());
        $this->assertSame("ExampleUser's Timeline ~ PSN 100%", $context->getTitle());
        $this->assertSame('ExampleUser', $context->getPlayerOnlineId());
        $this->assertSame(123, $context->getPlayerAccountId());
        $this->assertTrue($context->shouldShowTimeline());
        $this->assertFalse($context->isPlayerFlagged());
        $this->assertFalse($context->isPlayerPrivate());
        $this->assertSame($timelineData, $context->getTimelineData());

        $links = $context->getPlayerNavigation()->getLinks();
        $timelineLink = null;

        foreach ($links as $link) {
            if ($link->getLabel() === 'Timeline') {
                $timelineLink = $link;
                break;
            }
        }

        $this->assertTrue($timelineLink instanceof PlayerNavigationLink);
        $this->assertTrue($timelineLink->isActive());
        $this->assertSame('/player/ExampleUser/timeline', $timelineLink->getUrl());
    }

    public function testContextReflectsPlayerStatuses(): void
    {
        $summary = new PlayerSummary(0, 0, null, 0);
        $timelineData = $this->createTimelineData();

        $flaggedPage = $this->createPage($summary, $timelineData, PlayerStatus::FLAGGED);
        $flaggedContext = PlayerTimelinePageContext::fromComponents(
            $flaggedPage,
            $summary,
            'FlaggedUser',
            99,
            PlayerStatus::FLAGGED
        );

        $this->assertTrue($flaggedContext->isPlayerFlagged());
        $this->assertTrue($flaggedContext->shouldShowFlaggedMessage());
        $this->assertFalse($flaggedContext->shouldShowTimeline());
        $this->assertSame(null, $flaggedContext->getTimelineData());

        $privatePage = $this->createPage($summary, $timelineData, PlayerStatus::PRIVATE_PROFILE);
        $privateContext = PlayerTimelinePageContext::fromComponents(
            $privatePage,
            $summary,
            'PrivateUser',
            88,
            PlayerStatus::PRIVATE_PROFILE
        );

        $this->assertTrue($privateContext->isPlayerPrivate());
        $this->assertTrue($privateContext->shouldShowPrivateMessage());
        $this->assertFalse($privateContext->shouldShowTimeline());
        $this->assertSame(null, $privateContext->getTimelineData());
    }

    public function testTheShowParameterChoosesTheView(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->exec(
            'CREATE TABLE trophy_title (np_communication_id TEXT, bronze INTEGER, silver INTEGER, gold INTEGER, platinum INTEGER);
            CREATE TABLE trophy_title_meta (np_communication_id TEXT, status INTEGER);
            CREATE TABLE trophy_title_player (np_communication_id TEXT, account_id INTEGER, bronze INTEGER, silver INTEGER, gold INTEGER, platinum INTEGER, progress INTEGER)'
        );
        $player = ['online_id' => 'PrivateUser', 'status' => PlayerStatus::PRIVATE_PROFILE->value];
        $getView = static fn (array $queryParameters): PlayerTimelineView
            => PlayerTimelinePageContext::fromGlobals($database, new Utility(), $player, 1, $queryParameters)->getView();

        $this->assertSame(PlayerTimelineView::Groups, $getView(['show' => 'groups']));
        $this->assertSame(PlayerTimelineView::Groups, $getView(PlayerTimelineView::Groups->toQueryParameters()));
        $this->assertSame(PlayerTimelineView::Games, $getView(PlayerTimelineView::Games->toQueryParameters()));
        $this->assertSame(PlayerTimelineView::Games, $getView(['show' => 'nope']));
        $this->assertSame(PlayerTimelineView::Games, $getView(['show' => ['groups']]));
        $this->assertSame([], PlayerTimelineView::Games->toQueryParameters());
    }

    private function createTimelineData(): PlayerTimelineData
    {
        $entry = PlayerTimelineEntry::fromRow([
            'game_id' => 12,
            'name' => 'Timeline Game',
            'progress' => 15,
            'first_trophy' => '2024-02-01',
            'last_trophy' => '2024-03-10',
        ]);

        return new PlayerTimelineData(
            new DateTimeImmutable('2024-02-01'),
            new DateTimeImmutable('2024-04-01'),
            [$entry]
        );
    }

    private function createPage(
        PlayerSummary $summary,
        ?PlayerTimelineData $timelineData,
        PlayerStatus $status
    ): PlayerTimelinePage {
        $summaryService = new readonly class ($summary) extends PlayerSummaryService {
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

        $timelineService = new class ($timelineData) extends PlayerTimelineService {
            private ?PlayerTimelineData $timelineData;

            public function __construct(?PlayerTimelineData $timelineData)
            {
                $this->timelineData = $timelineData;
            }

            public function getTimelineData(
                int $accountId,
                PlayerTimelineView $view = PlayerTimelineView::Games
            ): ?PlayerTimelineData {
                return $this->timelineData;
            }
        };

        return new PlayerTimelinePage($timelineService, $summaryService, 42, $status);
    }
}
