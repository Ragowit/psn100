<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PSN100\PlayerStatus;

/**
 * A player's trophies and ranks on a leaderboard.
 */
final readonly class LeaderboardStanding
{
    /**
     * @param ?PlayerRank $worldRank null when the leaderboard doesn't list the player
     * @param ?PlayerRank $countryRank null when the leaderboard doesn't list the player
     */
    public function __construct(
        public Leaderboard $leaderboard,
        public LeaderboardTrophies $trophies,
        public ?PlayerRank $worldRank,
        public ?PlayerRank $countryRank,
    ) {
    }

    /**
     * @param array<string, mixed> $row the columns of player, and the ranks from player_ranking
     */
    #[\NoDiscard]
    public static function fromRow(Leaderboard $leaderboard, array $row): self
    {
        return new self(
            $leaderboard,
            LeaderboardTrophies::fromPlayer($leaderboard, $row),
            self::createRank($leaderboard, $row, null),
            self::createRank($leaderboard, $row, (string) $row['country'])
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param ?string $country null for the rank among everyone
     */
    private static function createRank(Leaderboard $leaderboard, array $row, ?string $country): ?PlayerRank
    {
        $rank = (int) $row[$leaderboard->getRankColumn($country !== null)];

        if ($rank === 0 || (int) $row['status'] !== PlayerStatus::NORMAL->value) {
            return null;
        }

        return new PlayerRank(
            $leaderboard,
            (string) $row['online_id'],
            $country,
            $rank,
            (int) $row[$leaderboard->getLastWeekColumn($country !== null)]
        );
    }
}
