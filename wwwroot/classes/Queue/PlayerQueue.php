<?php

declare(strict_types=1);

namespace PSN100\Queue;

use PDO;
use PSN100\DatabaseLock;
use PSN100\ScanProgress;

/**
 * The players that visitors have asked to have scanned. The workers take them before everybody else, and begin with
 * the one who has waited the longest.
 */
final readonly class PlayerQueue
{
    public const int MAX_PLAYERS_PER_IP_ADDRESS = 10;

    private const string OWN_IP_ADDRESS = '127.0.0.1';

    public function __construct(private PDO $database)
    {
    }

    /**
     * A player who is in the queue already keeps the place there.
     *
     * @return bool False when the address has as many players in the queue as it can have.
     */
    #[\NoDiscard]
    public function add(string $onlineId, string $ipAddress): bool
    {
        // Two requests from the same address could otherwise both take its last place.
        return DatabaseLock::run(
            $this->database,
            'psn100_queue_' . md5($ipAddress),
            function () use ($onlineId, $ipAddress): bool {
                if (!$this->canAdd($onlineId, $ipAddress)) {
                    return false;
                }

                $this->insert($onlineId, $ipAddress);

                return true;
            }
        );
    }

    /**
     * For the players that the site itself wants to have scanned, which can be any number.
     */
    public function addForTheSite(string $onlineId): void
    {
        $this->insert($onlineId, self::OWN_IP_ADDRESS);
    }

    /**
     * @return int|null 1 for the player who is next. Null for a player who isn't in the queue.
     */
    public function findPosition(string $onlineId): ?int
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT (
                SELECT COUNT(*) + 1
                FROM player_queue earlier
                WHERE (earlier.request_time, earlier.online_id) < (queued.request_time, queued.online_id)
            )
            FROM player_queue queued
            WHERE queued.online_id = :online_id
            SQL
        );
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();
        $position = $query->fetchColumn();

        return $position === false ? null : (int) $position;
    }

    /**
     * What the worker that scans the player is doing. Null when nobody does. The player stays in the queue until the
     * scan is done.
     */
    public function findScanProgress(string $onlineId): ?ScanProgress
    {
        $query = $this->database->prepare('SELECT scan_progress FROM setting WHERE scanning = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();
        $worker = $query->fetch(PDO::FETCH_NUM);

        return $worker === false ? null : ScanProgress::fromJson($worker[0]);
    }

    private function canAdd(string $onlineId, string $ipAddress): bool
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT EXISTS (SELECT 1 FROM player_queue WHERE online_id = :online_id)
                OR (SELECT COUNT(*) FROM player_queue WHERE ip_address = :ip_address) < :max_players
            SQL
        );
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->bindValue(':ip_address', $ipAddress, PDO::PARAM_STR);
        $query->bindValue(':max_players', self::MAX_PLAYERS_PER_IP_ADDRESS, PDO::PARAM_INT);
        $query->execute();

        return (bool) $query->fetchColumn();
    }

    private function insert(string $onlineId, string $ipAddress): void
    {
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player_queue (online_id, ip_address)
            VALUES (:online_id, :ip_address)
            ON DUPLICATE KEY UPDATE online_id = player_queue.online_id
            SQL
        );
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->bindValue(':ip_address', $ipAddress, PDO::PARAM_STR);
        $query->execute();
    }
}
