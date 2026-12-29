<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PSN100\ListedPlayer;

/**
 * A player on a page of a leaderboard.
 */
final readonly class LeaderboardRow
{
    public function __construct(
        public ListedPlayer $player,
        public int $level,
        public int $progress,
        public LeaderboardTrophies $trophies,
        public int $points,
        public int $rank,
        public RankChange $rankChange,
    ) {
    }
}
