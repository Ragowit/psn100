<?php

declare(strict_types=1);

use PSN100\GameRecentPlayer;
use PSN100\GameRecentPlayersFilter;
use PSN100\GameRecentPlayersView;

require_once __DIR__ . '/TestCase.php';

final class GameRecentPlayersFilterTest extends TestCase
{
    public function testViewDefaultsToAllAndIsLeftOutOfLinks(): void
    {
        $filter = GameRecentPlayersFilter::fromArray(['show' => 'nope', 'country' => 'se']);

        $this->assertSame(GameRecentPlayersView::All, $filter->getView());
        $this->assertSame(['country' => 'se'], $filter->getFilterParameters());
        $this->assertSame(['country' => 'se', 'show' => 'completed'], $filter->withView(GameRecentPlayersView::Completed));
    }

    public function testCompletedViewIsKeptInFilterLinks(): void
    {
        $filter = GameRecentPlayersFilter::fromArray(['show' => 'Completed', 'avatar' => 'a.png']);

        $this->assertTrue($filter->isView(GameRecentPlayersView::Completed));
        $this->assertSame(['avatar' => 'a.png', 'show' => 'completed', 'country' => 'se'], $filter->withCountry('se'));
        $this->assertSame(['avatar' => 'a.png'], $filter->withView(GameRecentPlayersView::All));
    }

    public function testDisplayDateUsesLastTrophyDateInCompletedView(): void
    {
        $player = GameRecentPlayer::fromArray([
            'last_known_date' => '2024-02-01 00:00:00',
            'last_trophy_date' => '2024-01-15 12:00:00',
        ]);
        $withoutDate = GameRecentPlayer::fromArray(['last_known_date' => '2024-02-01 00:00:00']);

        $this->assertSame('2024-01-15 12:00:00', $player->getDisplayDate(GameRecentPlayersView::Completed));
        $this->assertSame('2024-02-01 00:00:00', $player->getDisplayDate(GameRecentPlayersView::All));
        $this->assertSame('2024-02-01 00:00:00', $withoutDate->getDisplayDate(GameRecentPlayersView::Completed));
    }
}
