<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

/**
 * The leaderboards of all players. Each has points of its own, and divides the trophies in its own way.
 */
enum Leaderboard: string
{
    case Trophy = 'trophy';
    case Rarity = 'rarity';
    case Difficulty = 'difficulty';

    public function getPath(): string
    {
        return '/leaderboard/' . $this->value;
    }

    /**
     * The column in `player_ranking` with a player's rank, among everyone or among the players of the same country.
     */
    public function getRankColumn(bool $inCountry): string
    {
        return match ($this) {
            self::Trophy => $inCountry ? 'ranking_country' : 'ranking',
            self::Rarity => $inCountry ? 'rarity_ranking_country' : 'rarity_ranking',
            self::Difficulty => $inCountry ? 'in_game_rarity_ranking_country' : 'in_game_rarity_ranking',
        };
    }

    /**
     * The column in `player` with the same rank a week ago.
     */
    public function getLastWeekColumn(bool $inCountry): string
    {
        return match ($this) {
            self::Trophy => $inCountry ? 'rank_country_last_week' : 'rank_last_week',
            self::Rarity => $inCountry ? 'rarity_rank_country_last_week' : 'rarity_rank_last_week',
            self::Difficulty => $inCountry
                ? 'in_game_rarity_rank_country_last_week'
                : 'in_game_rarity_rank_last_week',
        };
    }

    /**
     * The column in `player` with the points that decide the rank.
     */
    public function getPointsColumn(): string
    {
        return match ($this) {
            self::Trophy => 'points',
            self::Rarity => 'rarity_points',
            self::Difficulty => 'in_game_rarity_points',
        };
    }

    /**
     * The columns in `player` with the number of trophies of each kind, by the name of the kind.
     *
     * @return non-empty-array<string, string>
     */
    public function getTrophyColumns(): array
    {
        return match ($this) {
            self::Trophy => [
                'Platinum' => 'platinum',
                'Gold' => 'gold',
                'Silver' => 'silver',
                'Bronze' => 'bronze',
            ],
            self::Rarity => [
                'Legendary' => 'legendary',
                'Epic' => 'epic',
                'Rare' => 'rare',
                'Uncommon' => 'uncommon',
                'Common' => 'common',
            ],
            self::Difficulty => [
                'Legendary' => 'in_game_legendary',
                'Epic' => 'in_game_epic',
                'Rare' => 'in_game_rare',
                'Uncommon' => 'in_game_uncommon',
                'Common' => 'in_game_common',
            ],
        };
    }
}
