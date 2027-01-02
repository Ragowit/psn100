<?php

declare(strict_types=1);

use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\PlayerRank;

final class PlayerRankTest extends TestCase
{
    public function testTheLinkOpensThePageThatListsThePlayer(): void
    {
        $urls = [
            1 => '/leaderboard/trophy?page=1&player=player-one#player-one',
            50 => '/leaderboard/trophy?page=1&player=player-one#player-one',
            51 => '/leaderboard/trophy?page=2&player=player-one#player-one',
            120 => '/leaderboard/trophy?page=3&player=player-one#player-one',
        ];

        foreach ($urls as $rank => $url) {
            $this->assertSame($url, new PlayerRank(Leaderboard::Trophy, 'player-one', null, $rank, 150)->getUrl());
        }
    }

    public function testTheRankInACountryLinksToTheLeaderboardOfThatCountry(): void
    {
        $rank = new PlayerRank(Leaderboard::Rarity, 'player-four', 'de', 50, 0);

        $this->assertSame('/leaderboard/rarity?country=de&page=1&player=player-four#player-four', $rank->getUrl());
    }

    public function testTheChangeSinceLastWeekFollowsTheRank(): void
    {
        $this->assertSame(
            '<a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"'
                . ' href="/leaderboard/trophy?page=3&amp;player=player-one#player-one">120</a>'
                . ' <span class="fs-6"><span style="color: #0bd413;">(+30)</span></span>',
            new PlayerRank(Leaderboard::Trophy, 'player-one', null, 120, 150)->render()
        );
        $this->assertStringContainsString(
            '>120</a> <span class="fs-6"><span>(New!)</span></span>',
            new PlayerRank(Leaderboard::Trophy, 'player-one', null, 120, 0)->render()
        );
    }
}
