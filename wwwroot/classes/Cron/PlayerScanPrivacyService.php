<?php

declare(strict_types=1);

namespace PSN100\Cron;

use DateTimeImmutable;
use PDO;
use PSN100\Admin\DeletePlayerService;
use PSN100\PlayerStatus;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\TrophySummary;
use PSN100\PlayStation\TrophyUser;
use PSN100\Psn100Logger;
use RuntimeException;

/**
 * Marks players as private or missing at Sony, and deletes those who stay that way.
 */
final readonly class PlayerScanPrivacyService
{
    /** How long the data of a private or missing player is kept. The privacy page states this period. */
    private const string PRIVATE_RETENTION = '+3 months';

    private PlayerScanQueue $queue;
    private DeletePlayerService $deletePlayerService;
    private Psn100Logger $logger;

    public function __construct(private PDO $database, private PlayerScanRetries $retries)
    {
        $this->queue = new PlayerScanQueue($database);
        $this->deletePlayerService = new DeletePlayerService($database);
        $this->logger = new Psn100Logger($database);
    }

    /**
     * The first request about the player's trophies, so this is where a private profile shows.
     *
     * @return TrophySummary|null Null when the player doesn't share their trophies. They are then marked as private.
     * @throws RestartScanException Before that, because the next answer may be another one.
     */
    public function fetchTrophySummary(TrophyUser $user): ?TrophySummary
    {
        try {
            $summary = $user->trophySummary();
        } catch (PsnException $exception) {
            if ($this->retries->isFirst('trophy summary')) {
                throw new RestartScanException('Unable to read the trophies of the player.', 60, $exception);
            }

            if ($exception->isTransient()) {
                // A rejected worker token, for example, is not a private profile. Marking it as one would drop the
                // player from the leaderboards until the next monthly retry.
                throw $exception;
            }

            $this->markAsPrivate($user->accountId(), $user->onlineId());

            return null;
        }

        $this->endPrivateRetention($user->accountId());

        return $summary;
    }

    private function markAsPrivate(string $accountId, string $queueOnlineId): void
    {
        $this->markAsUnreadable(PlayerStatus::PRIVATE_PROFILE, $accountId, $queueOnlineId);
    }

    /**
     * For accounts that Sony answers 404 for. Going from private to missing or back does not
     * restart the retention period: the profile has not been readable in between.
     */
    public function markAsMissing(string $accountId, string $queueOnlineId): void
    {
        $this->markAsUnreadable(PlayerStatus::UNAVAILABLE, $accountId, $queueOnlineId);
    }

    /**
     * Players tagged as cheaters keep that status; only private_since tells that they can't be
     * read. Private players who go missing stay private, so their trophies stay hidden.
     */
    private function markAsUnreadable(PlayerStatus $status, string $accountId, string $queueOnlineId): void
    {
        // private_since must be assigned before status: MySQL uses the new value of a column
        // that was assigned earlier in the same statement.
        $query = $this->database->prepare(
            'UPDATE player
            SET private_since = CASE
                    WHEN `status` IN (:private_status, :missing_status, :flagged_status)
                        AND private_since IS NOT NULL
                        THEN private_since
                    ELSE NOW()
                END,
                `status` = CASE
                    WHEN `status` IN (:kept_flagged_status, :kept_private_status) THEN `status`
                    ELSE :status
                END,
                last_updated_date = NOW()
            WHERE account_id = :account_id'
        );
        $query->bindValue(':private_status', PlayerStatus::PRIVATE_PROFILE->value, PDO::PARAM_INT);
        $query->bindValue(':missing_status', PlayerStatus::UNAVAILABLE->value, PDO::PARAM_INT);
        $query->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $query->bindValue(':kept_flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $query->bindValue(':kept_private_status', PlayerStatus::PRIVATE_PROFILE->value, PDO::PARAM_INT);
        $query->bindValue(':status', $status->value, PDO::PARAM_INT);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        $this->queue->remove($queueOnlineId);
        $this->deleteIfUnreadableForTooLong($accountId);
    }

    /**
     * Private profiles are checked monthly and missing accounts daily, so a player is only
     * deleted after several checks in a row could not read the profile, the last one just now.
     */
    private function deleteIfUnreadableForTooLong(string $accountId): void
    {
        $query = $this->database->prepare(
            'SELECT private_since, NOW() AS checked_at
            FROM player
            WHERE account_id = :account_id AND private_since IS NOT NULL'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        /** @var array{private_since: string, checked_at: string}|false $player */
        $player = $query->fetch(PDO::FETCH_ASSOC);

        if ($player === false) {
            return;
        }

        $deleteFrom = new DateTimeImmutable($player['private_since'])->modify(self::PRIVATE_RETENTION);

        if (new DateTimeImmutable($player['checked_at']) < $deleteFrom) {
            return;
        }

        try {
            $this->deletePlayerService->deletePlayerByAccountId($accountId, keepCheatRecord: true);
        } catch (RuntimeException $exception) {
            // The next check tries again.
            $this->logger->log(sprintf(
                'Could not delete private or missing player (%s): %s',
                $accountId,
                $exception->getPrevious()?->getMessage() ?? $exception->getMessage()
            ));
        }
    }

    /**
     * The status is only updated when the whole scan succeeds. The retention period must end here,
     * or a player who was public during a failed scan could be deleted too early.
     */
    private function endPrivateRetention(string $accountId): void
    {
        $query = $this->database->prepare(
            'UPDATE player SET private_since = NULL
            WHERE account_id = :account_id AND private_since IS NOT NULL'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }
}
