<?php

declare(strict_types=1);

use PSN100\Leaderboard\Leaderboard;
use PSN100\Routing\LeaderboardRouteHandler;

require_once __DIR__ . '/TestCase.php';

final class LeaderboardRouteHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        unset($_SERVER['QUERY_STRING']);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['QUERY_STRING']);
    }

    public function testEveryLeaderboardHasAnAddress(): void
    {
        foreach (Leaderboard::cases() as $leaderboard) {
            $segments = array_slice(explode('/', $leaderboard->getPath()), 2);
            $result = new LeaderboardRouteHandler()->handle($segments);

            $this->assertSame('leaderboard.php', $result->getInclude());
            $this->assertSame(['leaderboard' => $leaderboard], $result->getVariables());
        }
    }

    public function testFormerAddressesRedirectWithTheirFilters(): void
    {
        $handler = new LeaderboardRouteHandler();

        $this->assertSame('/leaderboard/difficulty', $handler->handle(['in-game-rarity'])->getRedirect());

        $_SERVER['QUERY_STRING'] = 'country=us&page=2';
        $this->assertSame(
            '/leaderboard/difficulty?country=us&page=2',
            $handler->handle(['in-game-rarity'])->getRedirect()
        );
        $this->assertSame('/leaderboard/trophy?country=us&page=2', $handler->handle(['main'])->getRedirect());
    }

    public function testAnythingElseRedirectsToTheTrophyLeaderboard(): void
    {
        $_SERVER['QUERY_STRING'] = 'page=2';

        foreach ([[], [''], ['unknown']] as $segments) {
            $result = new LeaderboardRouteHandler()->handle($segments);

            $this->assertFalse($result->shouldInclude());
            $this->assertSame('/leaderboard/trophy', $result->getRedirect());
        }
    }
}
