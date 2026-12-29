<?php

declare(strict_types=1);

use PSN100\PlayerRouteView;
use PSN100\RouteName;

require_once __DIR__ . '/TestCase.php';

final class RouteNameTest extends TestCase
{
    public function testAPathHasEverySegmentWithAValueEncoded(): void
    {
        $this->assertSame('/game', RouteName::Game->getPath());
        $this->assertSame('/game/42-example-game', RouteName::Game->getPath('42-example-game', null));
        $this->assertSame('/game/42-example-game', RouteName::Game->getPath('42-example-game', ''));
        $this->assertSame('/game-history/42/Some_One-1', RouteName::GameHistory->getPath('42', 'Some_One-1'));
        $this->assertSame('/player/Queue%20%3CUser%3E', RouteName::Player->getPath('Queue <User>'));
    }

    public function testAPlayersOtherPagesAreBelowThePlayer(): void
    {
        $this->assertSame('/player/Bad%20User/report', PlayerRouteView::Report->getPath('Bad User'));
    }
}
