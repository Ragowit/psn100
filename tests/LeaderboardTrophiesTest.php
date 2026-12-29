<?php

declare(strict_types=1);

use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\LeaderboardTrophies;

final class LeaderboardTrophiesTest extends TestCase
{
    private const array PLAYER = [
        'platinum' => '1', 'gold' => '20', 'silver' => '300', 'bronze' => '4000',
        'legendary' => '5', 'epic' => '6', 'rare' => '7', 'uncommon' => '8', 'common' => '9000',
        'in_game_legendary' => '1', 'in_game_epic' => '2', 'in_game_rare' => '3', 'in_game_uncommon' => '4',
        'in_game_common' => '5',
    ];

    public function testTheTrophyLeaderboardDividesByTypeWithIcons(): void
    {
        $trophies = LeaderboardTrophies::fromPlayer(Leaderboard::Trophy, self::PLAYER);

        $this->assertSame(4321, $trophies->getTotal());
        $this->assertSame(
            [
                '<img src="/img/trophy-platinum.svg" alt="Platinum" height="18">'
                    . ' <span class="trophy-platinum" title="Platinum">1</span>',
                '<img src="/img/trophy-gold.svg" alt="Gold" height="18">'
                    . ' <span class="trophy-gold" title="Gold">20</span>',
                '<img src="/img/trophy-silver.svg" alt="Silver" height="18">'
                    . ' <span class="trophy-silver" title="Silver">300</span>',
                '<img src="/img/trophy-bronze.svg" alt="Bronze" height="18">'
                    . ' <span class="trophy-bronze" title="Bronze">4,000</span>',
            ],
            $trophies->render()
        );
    }

    public function testTheOtherLeaderboardsDivideByRarity(): void
    {
        $this->assertSame(
            [
                '<span class="trophy-legendary" title="Legendary">5</span>',
                '<span class="trophy-epic" title="Epic">6</span>',
                '<span class="trophy-rare" title="Rare">7</span>',
                '<span class="trophy-uncommon" title="Uncommon">8</span>',
                '<span class="trophy-common" title="Common">9,000</span>',
            ],
            LeaderboardTrophies::fromPlayer(Leaderboard::Rarity, self::PLAYER)->render()
        );
        $this->assertSame(15, LeaderboardTrophies::fromPlayer(Leaderboard::Difficulty, self::PLAYER)->getTotal());
    }
}
