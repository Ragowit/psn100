<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;

/**
 * The players that somebody has asked to have scanned. They go before everybody else, see PlayerScanQueueSelector.
 */
final readonly class PlayerScanQueue
{
    public function __construct(private PDO $database)
    {
    }

    public function remove(string $onlineId): void
    {
        $query = $this->database->prepare('DELETE FROM player_queue WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();
    }

    public function rename(string $onlineId, string $newOnlineId): void
    {
        // The player may be queued under both names. The old one is then left for the statement below.
        $query = $this->database->prepare(
            'UPDATE IGNORE player_queue SET online_id = :new_online_id WHERE online_id = :online_id'
        );
        $query->bindValue(':new_online_id', $newOnlineId, PDO::PARAM_STR);
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $this->remove($onlineId);
    }

    /**
     * The player has had their turn. The date decides when the next one is.
     *
     * @param string|null $accountId Null for a player who isn't here yet. Nothing but the queue knows about them.
     */
    public function finish(string $onlineId, ?string $accountId): void
    {
        $this->remove($onlineId);
        $this->saveDate($accountId, 'NOW()');
    }

    /**
     * Lets others go first, when Sony's answers about the player can't be used.
     *
     * @param string|null $accountId See finish().
     */
    public function postpone(string $onlineId, ?string $accountId): void
    {
        $this->remove($onlineId);
        $this->saveDate($accountId, 'COALESCE(last_updated_date + INTERVAL 1 HOUR, NOW())');
    }

    private function saveDate(?string $accountId, string $date): void
    {
        if ($accountId === null) {
            return;
        }

        $query = $this->database->prepare(
            "UPDATE player SET last_updated_date = {$date} WHERE account_id = :account_id"
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }
}
