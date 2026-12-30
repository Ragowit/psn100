<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\LeaderboardStanding;

/**
 * The player whose pages are shown.
 */
final readonly class Player
{
    /**
     * @param int $progress how many percent of the way to the next level
     * @param int $hiddenTrophies the trophies that Sony counts, but the site can't see
     * @param int $rank among everyone on the trophy leaderboard, 0 without one
     * @param list<LeaderboardStanding> $standings one for each leaderboard
     */
    public function __construct(
        public int $accountId,
        public string $onlineId,
        public PlayerStatus $status = PlayerStatus::NORMAL,
        public string $country = '',
        public string $avatarUrl = '',
        public string $aboutMe = '',
        public ?string $lastUpdatedDate = null,
        public int $level = 0,
        public int $progress = 0,
        public TrophyCounts $trophies = new TrophyCounts(),
        public int $hiddenTrophies = 0,
        public int $rank = 0,
        public array $standings = [],
    ) {
    }

    /**
     * @param array<string, mixed> $row the columns of player, and the ranks from player_ranking
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            accountId: (int) $row['account_id'],
            onlineId: (string) $row['online_id'],
            status: PlayerStatus::fromValue((int) $row['status']),
            country: (string) $row['country'],
            avatarUrl: (string) $row['avatar_url'],
            aboutMe: (string) $row['about_me'],
            lastUpdatedDate: isset($row['last_updated_date']) ? (string) $row['last_updated_date'] : null,
            level: (int) $row['level'],
            progress: (int) $row['progress'],
            trophies: TrophyCounts::fromRow($row),
            hiddenTrophies: max(0, (int) $row['trophy_count_sony'] - (int) $row['trophy_count_npwr']),
            rank: (int) $row['ranking'],
            standings: array_map(
                static fn (Leaderboard $leaderboard): LeaderboardStanding
                    => LeaderboardStanding::fromRow($leaderboard, $row),
                Leaderboard::cases()
            ),
        );
    }
}
