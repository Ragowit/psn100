<?php

declare(strict_types=1);

use PSN100\Game\GamePlayerList;
use PSN100\RouteName;

require_once __DIR__ . '/TestCase.php';

final class GamePlayerListTest extends TestCase
{
    public function testTheAddressChoosesOneOfThePagesLists(): void
    {
        $leaderboard = RouteName::GameLeaderboard;
        $recentPlayers = RouteName::GameRecentPlayers;
        $cases = [
            [$leaderboard, [], GamePlayerList::Progress],
            [$leaderboard, ['sort' => 'fastest', 'country' => 'se'], GamePlayerList::Fastest],
            [$leaderboard, ['sort' => 'unknown'], GamePlayerList::Progress],
            [$leaderboard, ['sort' => ['fastest']], GamePlayerList::Progress],
            [$leaderboard, ['show' => 'completed'], GamePlayerList::Progress],
            [$recentPlayers, [], GamePlayerList::Recent],
            [$recentPlayers, ['show' => 'completed'], GamePlayerList::Completed],
            [$recentPlayers, ['sort' => 'fastest'], GamePlayerList::Recent],
        ];

        foreach ($cases as [$page, $query, $expected]) {
            $this->assertSame($expected, GamePlayerList::fromQuery($page, $query));
        }
    }

    public function testEachListCanBeLinkedTo(): void
    {
        foreach ([RouteName::GameLeaderboard, RouteName::GameRecentPlayers] as $page) {
            foreach (GamePlayerList::onPage($page) as $list) {
                $this->assertSame($list, GamePlayerList::fromQuery($page, $list->getQuery()));
            }
        }
    }
}
