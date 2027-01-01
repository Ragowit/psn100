<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PDOException;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\ScanProgress;

/**
 * What a scan worker is doing, for the worker page and for those who wait for a scan.
 *
 * It is also what keeps two workers from scanning the same player: a name can only be in one worker's row.
 */
final readonly class ScanWorkerStatus
{
    /** MySQL's error code for a value that another row has already. */
    private const int DUPLICATE_KEY = 1062;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private int $workerId, private \Closure $sleeper)
    {
    }

    /**
     * @return bool False when another worker has the player.
     */
    #[\NoDiscard]
    public function reservePlayer(string $onlineId): bool
    {
        try {
            $this->saveScanning($onlineId);
        } catch (PDOException $exception) {
            return ($exception->errorInfo[1] ?? null) === self::DUPLICATE_KEY ? false : throw $exception;
        }

        return true;
    }

    /**
     * The name in the row of a worker without a player is the worker's number.
     */
    public function releasePlayer(): void
    {
        $this->saveScanning((string) $this->workerId);
    }

    public function showMessage(string $message): void
    {
        $this->saveProgress(ScanProgress::message($message));
    }

    /**
     * Tells why nothing happens while the worker waits.
     */
    public function waitBeforeRetrying(string $reason, int $seconds): void
    {
        $duration = $seconds === 60 ? '1 minute' : $seconds . ' seconds';
        $this->showMessage(sprintf('%s Waiting %s before retrying.', $reason, $duration));
        ($this->sleeper)($seconds);
    }

    public function showTitle(UserTrophyTitle $title, int $current, int $total): void
    {
        $this->saveProgress(ScanProgress::game($title, $current, $total));
    }

    private function saveScanning(string $scanning): void
    {
        $query = $this->database->prepare(
            'UPDATE setting SET scanning = :scanning, scan_progress = NULL WHERE id = :worker_id'
        );
        $query->bindValue(':scanning', $scanning, PDO::PARAM_STR);
        $query->bindValue(':worker_id', $this->workerId, PDO::PARAM_INT);
        $query->execute();
    }

    private function saveProgress(ScanProgress $progress): void
    {
        $query = $this->database->prepare('UPDATE setting SET scan_progress = :scan_progress WHERE id = :worker_id');
        $query->bindValue(':scan_progress', $progress->toJson(), PDO::PARAM_STR);
        $query->bindValue(':worker_id', $this->workerId, PDO::PARAM_INT);
        $query->execute();
    }
}
