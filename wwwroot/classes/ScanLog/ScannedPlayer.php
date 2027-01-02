<?php

declare(strict_types=1);

namespace PSN100\ScanLog;

use PSN100\Leaderboard\RankChange;
use PSN100\ListedPlayer;
use PSN100\PlayerLevel;
use PSN100\PlayerStatus;

/**
 * A player in the scan log.
 */
final readonly class ScannedPlayer
{
    /**
     * What fromRow() reads, from player p and player_ranking r.
     */
    public const string COLUMNS = ListedPlayer::COLUMNS
        . ', p.last_updated_date, p.status, p.level, p.progress, p.rank_last_week, r.ranking';

    /**
     * @param ?int $rank null for a player who isn't on the leaderboards
     * @param int $rankLastWeek 0 for a player who wasn't on them
     * @param ?PlayerLevel $level null for a player whose trophies the site doesn't show
     */
    private function __construct(
        public ListedPlayer $player,
        public string $scannedAt,
        private PlayerStatus $status,
        public ?int $rank,
        private int $rankLastWeek,
        public ?PlayerLevel $level,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        $status = PlayerStatus::fromValue((int) $row['status']);

        return new self(
            ListedPlayer::fromRow($row),
            (string) $row['last_updated_date'],
            $status,
            $status === PlayerStatus::NORMAL && $row['ranking'] !== null ? (int) $row['ranking'] : null,
            (int) $row['rank_last_week'],
            $status->isRestricted() ? null : new PlayerLevel((int) $row['level'], (int) $row['progress']),
        );
    }

    /**
     * Why the player isn't on the leaderboards, or how the rank has changed since last week. As HTML.
     */
    #[\NoDiscard]
    public function renderRemark(): string
    {
        $status = $this->status->label();
        $change = RankChange::fromRanks($this->rank ?? 0, $this->rankLastWeek);

        return match (true) {
            $status !== null => "<span style=\"color: #9d9d9d;\">({$status})</span>",
            $this->rank === null && !$change->isNew() => '',
            default => $change->render(),
        };
    }
}
