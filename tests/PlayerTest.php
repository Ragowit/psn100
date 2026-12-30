<?php

declare(strict_types=1);

use PSN100\Leaderboard\Leaderboard;
use PSN100\Player;
use PSN100\PlayerStatus;
use PSN100\TrophyCounts;

require_once __DIR__ . '/TestCase.php';

final class PlayerTest extends TestCase
{
    private const array ROW = [
        'account_id' => '1882371903386905898',
        'online_id' => 'Hunter',
        'country' => 'se',
        'avatar_url' => 'avatar.png',
        'about_me' => 'Hi!',
        'last_updated_date' => '2026-12-29 23:00:00',
        'status' => 0,
        'level' => 401,
        'progress' => 55,
        'bronze' => 40,
        'silver' => 30,
        'gold' => 20,
        'platinum' => 10,
        'trophy_count_npwr' => 100,
        'trophy_count_sony' => 103,
        'common' => 5,
        'uncommon' => 4,
        'rare' => 3,
        'epic' => 2,
        'legendary' => 1,
        'in_game_common' => 1,
        'in_game_uncommon' => 2,
        'in_game_rare' => 3,
        'in_game_epic' => 4,
        'in_game_legendary' => 6,
        'ranking' => 60,
        'ranking_country' => 6,
        'rank_last_week' => 61,
        'rank_country_last_week' => 6,
        'rarity_ranking' => 70,
        'rarity_ranking_country' => 7,
        'rarity_rank_last_week' => 60,
        'rarity_rank_country_last_week' => 0,
        'in_game_rarity_ranking' => 180,
        'in_game_rarity_ranking_country' => 8,
        'in_game_rarity_rank_last_week' => 190,
        'in_game_rarity_rank_country_last_week' => 9,
    ];

    public function testIsCreatedFromTheTable(): void
    {
        $player = Player::fromRow(self::ROW);

        $this->assertSame([1882371903386905898, 'Hunter', 'se'], [$player->accountId, $player->onlineId, $player->country]);
        $this->assertSame(['avatar.png', 'Hi!', '2026-12-29 23:00:00'], [$player->avatarUrl, $player->aboutMe, $player->lastUpdatedDate]);
        $this->assertSame([PlayerStatus::NORMAL, 401, 55, 60], [$player->status, $player->level, $player->progress, $player->rank]);
        $this->assertSame((array) new TrophyCounts(40, 30, 20, 10), (array) $player->trophies);
        $this->assertSame(3, $player->hiddenTrophies);
    }

    public function testANewPlayerHasNothingYet(): void
    {
        $player = Player::fromRow(
            ['avatar_url' => null, 'last_updated_date' => null, 'status' => 99, 'ranking' => null] + self::ROW
        );

        $this->assertSame(['', null, 0], [$player->avatarUrl, $player->lastUpdatedDate, $player->rank]);
    }

    public function testNoTrophiesAreHiddenWhenSonyCountsFewer(): void
    {
        $this->assertSame(0, Player::fromRow(['trophy_count_sony' => 99] + self::ROW)->hiddenTrophies);
    }

    public function testEveryLeaderboardHasARankInTheWorldAndInTheCountry(): void
    {
        $expected = [
            [100, '/leaderboard/trophy?page=2&amp;player', '60', '+1', '/leaderboard/trophy?country=se&amp;page=1', '6', '='],
            [15, '/leaderboard/rarity?page=2&amp;player', '70', '-10', '/leaderboard/rarity?country=se&amp;page=1', '7', 'New!'],
            [16, '/leaderboard/difficulty?page=4&amp;player', '180', '+10', '/leaderboard/difficulty?country=se&amp;page=1', '8', '+1'],
        ];
        $standings = Player::fromRow(self::ROW)->standings;
        $this->assertSame(Leaderboard::cases(), array_column($standings, 'leaderboard'));

        foreach ($standings as $index => $standing) {
            [$trophies, $worldUrl, $worldRank, $worldChange, $countryUrl, $countryRank, $countryChange] = $expected[$index];
            $world = $standing->worldRank?->render() ?? '';
            $country = $standing->countryRank?->render() ?? '';

            $this->assertSame($trophies, $standing->trophies->getTotal());
            $this->assertStringContainsString("href=\"{$worldUrl}", $world);
            $this->assertStringContainsString(">{$worldRank}</a>", $world);
            $this->assertStringContainsString(">({$worldChange})</span>", $world);
            $this->assertStringContainsString("href=\"{$countryUrl}", $country);
            $this->assertStringContainsString(">{$countryRank}</a>", $country);
            $this->assertStringContainsString(">({$countryChange})</span>", $country);
        }
    }

    public function testAPlayerThatIsNotListedHasNoRank(): void
    {
        $this->assertSame(null, Player::fromRow(['ranking' => null] + self::ROW)->standings[0]->worldRank);

        // The ranks of a player whose status has changed since they were calculated.
        foreach (PlayerStatus::cases() as $status) {
            foreach (Player::fromRow(['status' => $status->value] + self::ROW)->standings as $standing) {
                $this->assertSame($status === PlayerStatus::NORMAL, $standing->worldRank !== null);
                $this->assertSame($status === PlayerStatus::NORMAL, $standing->countryRank !== null);
            }
        }
    }
}
