<?php

declare(strict_types=1);

use PSN100\GameNavigationRenderer;
use PSN100\RouteName;

require_once __DIR__ . '/TestCase.php';

final class GameNavigationRendererTest extends TestCase
{
    public function testLinksKeepThePlayerAndMarkTheCurrentPage(): void
    {
        $html = (new GameNavigationRenderer())->render(RouteName::GameRecentPlayers, '12-game', 'A&B c');

        $this->assertSame(
            '<div class="btn-group flex-wrap">'
                . '<a class="btn btn-outline-primary" href="/game/12-game/A%26B%20c">Trophies</a>'
                . '<a class="btn btn-outline-primary" href="/game-leaderboard/12-game/A%26B%20c">Leaderboard</a>'
                . '<a class="btn btn-primary active" href="/game-recent-players/12-game/A%26B%20c">Recent Players</a>'
                . '<a class="btn btn-outline-primary" href="/game-history/12-game/A%26B%20c">History</a>'
                . '</div>',
            $html
        );
    }

    public function testLinksWithoutAPlayer(): void
    {
        $html = (new GameNavigationRenderer())->render(RouteName::Game, '12-game', null);

        $this->assertStringContainsString('<a class="btn btn-primary active" href="/game/12-game">Trophies</a>', $html);
        $this->assertStringContainsString('href="/game-history/12-game">History</a>', $html);
    }
}
