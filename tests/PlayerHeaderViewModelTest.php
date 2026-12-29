<?php

declare(strict_types=1);

use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\PlayerRank;
use PSN100\PlayerHeaderViewModel;
use PSN100\PlayerStatus;
use PSN100\PlayerSummary;
use PSN100\Utility;

final class PlayerHeaderViewModelTest extends TestCase
{
    private const array PLAYER = [
        'online_id' => 'Hunter',
        'country' => 'se',
        'status' => 0,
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

    public function testEveryLeaderboardHasARankInTheWorldAndInTheCountry(): void
    {
        $header = self::createHeader([]);
        $expected = [
            ['/leaderboard/trophy?page=2&amp;player', '60', '+1', '/leaderboard/trophy?country=se&amp;page=1', '6', '='],
            ['/leaderboard/rarity?page=2&amp;player', '70', '-10', '/leaderboard/rarity?country=se&amp;page=1', '7', 'New!'],
            ['/leaderboard/difficulty?page=4&amp;player', '180', '+10', '/leaderboard/difficulty?country=se&amp;page=1', '8', '+1'],
        ];

        foreach (Leaderboard::cases() as $index => $leaderboard) {
            [$worldUrl, $worldRank, $worldChange, $countryUrl, $countryRank, $countryChange] = $expected[$index];
            $world = $header->getWorldRank($leaderboard)?->render() ?? '';
            $country = $header->getCountryRank($leaderboard)?->render() ?? '';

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
        $this->assertSame(null, self::createHeader(['ranking' => null])->getWorldRank(Leaderboard::Trophy));

        // The ranks of a player whose status has changed since they were calculated.
        foreach (PlayerStatus::cases() as $status) {
            $header = self::createHeader(['status' => $status->value]);

            foreach ([$header->getWorldRank(Leaderboard::Rarity), $header->getCountryRank(Leaderboard::Rarity)] as $rank) {
                $this->assertSame($status === PlayerStatus::NORMAL, $rank instanceof PlayerRank);
            }
        }
    }

    /**
     * @param array<string, mixed> $player what differs from the ranked player
     */
    private static function createHeader(array $player): PlayerHeaderViewModel
    {
        return new PlayerHeaderViewModel([...self::PLAYER, ...$player], new PlayerSummary(0, 0, null, 0), new Utility());
    }
}
