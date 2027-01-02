<?php

declare(strict_types=1);

namespace PSN100\ScanLog;

use PDO;
use PSN100\PlayerStatus;

/**
 * Which players have been scanned lately.
 */
final readonly class ScanLog
{
    private const int LENGTH = 10;

    public function __construct(private PDO $database)
    {
    }

    /**
     * The players who were scanned in the last 24 hours.
     */
    public function countScannedPlayers(): int
    {
        return $this->countPlayers('last_updated_date >= NOW() - INTERVAL 1 DAY');
    }

    /**
     * The players who weren't on the leaderboards last week.
     */
    public function countNewPlayers(): int
    {
        return $this->countPlayers('rank_last_week = 0 AND status = ' . PlayerStatus::NORMAL->value);
    }

    /**
     * @return list<ScannedPlayer> the latest one first
     */
    public function getLatestPlayers(): array
    {
        $columns = ScannedPlayer::COLUMNS;
        $query = $this->database->prepare(
            <<<SQL
            SELECT {$columns}
            FROM player p
                LEFT JOIN player_ranking r ON r.account_id = p.account_id
            ORDER BY p.last_updated_date DESC, p.account_id DESC
            LIMIT :length
            SQL
        );
        $query->bindValue(':length', self::LENGTH, PDO::PARAM_INT);
        $query->execute();

        return array_map(ScannedPlayer::fromRow(...), array_values($query->fetchAll(PDO::FETCH_ASSOC)));
    }

    private function countPlayers(string $condition): int
    {
        $query = $this->database->prepare("SELECT COUNT(*) FROM player WHERE {$condition}");
        $query->execute();

        return (int) $query->fetchColumn();
    }
}
