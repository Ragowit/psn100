<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Counts how often an address does something. The time that a limit is for begins with the first request, and the
 * first one after it begins the next.
 */
final readonly class IpRateLimitService
{
    private const int DELETE_BATCH_SIZE = 1000;

    public function __construct(private PDO $database)
    {
    }

    /**
     * @return bool False when the address has reached the limit.
     */
    #[\NoDiscard('Nothing stops the request unless the answer is checked.')]
    public function checkAndRecord(string $ipAddress, IpRateLimitBucket $bucket): bool
    {
        [$maxRequests, $seconds] = $bucket->limits();

        // A single statement, so that requests at the same moment are counted one after the other. The assignments
        // are made in order, and LAST_INSERT_ID() also tells the new count to PDO.
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO ip_rate_limit (bucket_key, window_start, request_count)
            VALUES (:bucket_key, NOW(), 1)
            ON DUPLICATE KEY UPDATE
                request_count = LAST_INSERT_ID(
                    IF(window_start <= NOW() - INTERVAL :seconds SECOND, 1, request_count + 1)
                ),
                window_start = IF(request_count = 1, NOW(), window_start)
            SQL
        );
        $query->bindValue(':bucket_key', self::getKey($ipAddress, $bucket), PDO::PARAM_STR);
        $query->bindValue(':seconds', $seconds, PDO::PARAM_INT);
        $query->execute();
        $isNew = $query->rowCount() === 1;

        return $isNew || (int) $this->database->lastInsertId() <= $maxRequests;
    }

    /**
     * Starts over from nothing for the address.
     */
    public function forget(string $ipAddress, IpRateLimitBucket $bucket): void
    {
        $query = $this->database->prepare('DELETE FROM ip_rate_limit WHERE bucket_key = :bucket_key');
        $query->bindValue(':bucket_key', self::getKey($ipAddress, $bucket), PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Deletes the counts that are too old to matter. A few at a time, because nobody is counted meanwhile.
     */
    public function deleteOld(): void
    {
        $query = $this->database->prepare(
            'DELETE FROM ip_rate_limit WHERE window_start < NOW() - INTERVAL 1 HOUR LIMIT :batch_size'
        );
        $query->bindValue(':batch_size', self::DELETE_BATCH_SIZE, PDO::PARAM_INT);

        do {
            $query->execute();
        } while ($query->rowCount() === self::DELETE_BATCH_SIZE);
    }

    private static function getKey(string $ipAddress, IpRateLimitBucket $bucket): string
    {
        return hash('sha256', $bucket->value . '|' . $ipAddress);
    }
}
