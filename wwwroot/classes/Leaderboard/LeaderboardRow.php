<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

/**
 * A player on a page of a leaderboard.
 */
final readonly class LeaderboardRow
{
    public function __construct(
        public string $onlineId,
        public string $avatarUrl,
        public string $country,
        public int $level,
        public int $progress,
        public bool $hasHiddenTrophies,
        public LeaderboardTrophies $trophies,
        public int $points,
        public int $rank,
        public RankChange $rankChange,
    ) {
    }
}
