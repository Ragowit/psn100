<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PDO;
use PSN100\PlayerStatus;

/**
 * Reads and trims player_queue for the admin queue page.
 */
final readonly class PlayerQueueAdminService
{
    public const int DEFAULT_ENTRY_LIMIT = 1000;

    /**
     * Positions follow the order the scan selector uses for queue requests
     * (request_time, then online_id), so position 1 is the next queue request
     * a free worker picks up. Window functions run before LIMIT, so positions
     * and per-IP counts cover the whole queue even when the list is capped.
     */
    private const string SQL_ENTRIES = <<<'SQL'
        SELECT
            pq.online_id,
            pq.request_time,
            pq.ip_address,
            ROW_NUMBER() OVER (ORDER BY pq.request_time, pq.online_id) AS position,
            COUNT(*) OVER (PARTITION BY pq.ip_address) AS ip_submission_count,
            p.account_id,
            p.status,
            s.id AS scanning_worker_id
        FROM
            player_queue pq
            LEFT JOIN player p ON p.online_id = pq.online_id
            LEFT JOIN setting s ON s.scanning = pq.online_id
        ORDER BY
            pq.request_time,
            pq.online_id
        LIMIT :limit
        SQL;

    private const string SQL_SUMMARY = <<<'SQL'
        SELECT
            COUNT(*) AS total_entries,
            COUNT(DISTINCT ip_address) AS distinct_ip_addresses,
            MIN(request_time) AS oldest_request_time
        FROM
            player_queue
        SQL;

    public function __construct(
        private PDO $database,
    ) {
    }

    /**
     * @return list<PlayerQueueEntry>
     */
    public function getEntries(int $limit = self::DEFAULT_ENTRY_LIMIT): array
    {
        $query = $this->database->prepare(self::SQL_ENTRIES);
        $query->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $query->execute();

        $entries = [];

        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
            $entries[] = $this->createEntry($row);
        }

        return $entries;
    }

    public function getSummary(): PlayerQueueSummary
    {
        $query = $this->database->prepare(self::SQL_SUMMARY);
        $query->execute();
        $row = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return new PlayerQueueSummary(0, 0, null);
        }

        $oldest = $row['oldest_request_time'] ?? null;

        return new PlayerQueueSummary(
            (int) ($row['total_entries'] ?? 0),
            (int) ($row['distinct_ip_addresses'] ?? 0),
            $oldest === null ? null : new DateTimeImmutable((string) $oldest),
        );
    }

    /**
     * Removes one player from the queue. Returns false when the player was not queued.
     */
    public function removeEntry(string $onlineId): bool
    {
        $query = $this->database->prepare('DELETE FROM player_queue WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        return $query->rowCount() > 0;
    }

    /**
     * Removes every queue entry submitted from the given IP address and returns how many were removed.
     */
    public function removeEntriesByIpAddress(string $ipAddress): int
    {
        $query = $this->database->prepare('DELETE FROM player_queue WHERE ip_address = :ip_address');
        $query->bindValue(':ip_address', $ipAddress, PDO::PARAM_STR);
        $query->execute();

        return $query->rowCount();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function createEntry(array $row): PlayerQueueEntry
    {
        $accountId = $row['account_id'] ?? null;
        $status = $row['status'] ?? null;
        $workerId = $row['scanning_worker_id'] ?? null;

        return new PlayerQueueEntry(
            (int) ($row['position'] ?? 0),
            (string) ($row['online_id'] ?? ''),
            new DateTimeImmutable((string) ($row['request_time'] ?? '')),
            (string) ($row['ip_address'] ?? ''),
            (int) ($row['ip_submission_count'] ?? 0),
            $accountId === null ? null : (string) $accountId,
            $status === null ? null : PlayerStatus::fromValue((int) $status),
            $workerId === null ? null : (int) $workerId,
        );
    }
}
