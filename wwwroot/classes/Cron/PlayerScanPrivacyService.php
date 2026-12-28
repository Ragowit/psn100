<?php

declare(strict_types=1);

namespace PSN100\Cron;

use DateTimeImmutable;
use Exception;
use PDO;
use PDOException;
use PSN100\Admin\DeletePlayerService;
use PSN100\PlayerStatus;
use PSN100\PlayStation\TrophyUser;
use PSN100\Psn100Logger;
use PSN100\PsnHttpExceptionClassifier;
use RuntimeException;
use TypeError;

/**
 * Marks players as private or missing at Sony, deletes those who stay that way, and resolves
 * trophy-summary access during scans.
 *
 * Encapsulates private-profile detection and persistence that were previously
 * embedded in ThirtyMinuteCronJob and PlayerScanProfileSynchronizer.
 */
final readonly class PlayerScanPrivacyService
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /** How long the data of a private or missing player is kept. The privacy page states this period. */
    private const string PRIVATE_RETENTION = '+3 months';

    private DeletePlayerService $deletePlayerService;
    private Psn100Logger $logger;

    public function __construct(
        private PDO $database,
        private WorkerScanCoordinator $workerScanCoordinator,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
        ?DeletePlayerService $deletePlayerService = null,
        ?Psn100Logger $logger = null,
    ) {
        $this->deletePlayerService = $deletePlayerService ?? new DeletePlayerService($database);
        $this->logger = $logger ?? new Psn100Logger($database);
    }

    public function markAsPrivateByOnlineId(string $onlineId): void
    {
        $this->markAsUnreadable(PlayerStatus::PRIVATE_PROFILE, 'online_id', $onlineId, $onlineId);
    }

    public function markAsPrivateByAccountId(string $accountId, string $queueOnlineId): void
    {
        $this->markAsUnreadable(PlayerStatus::PRIVATE_PROFILE, 'account_id', $accountId, $queueOnlineId);
    }

    /**
     * For accounts that Sony answers 404 for. Going from private to missing or back does not
     * restart the retention period: the profile has not been readable in between.
     */
    public function markAsMissing(string $accountId, string $queueOnlineId): void
    {
        $this->markAsUnreadable(PlayerStatus::UNAVAILABLE, 'account_id', $accountId, $queueOnlineId);
    }

    /**
     * Players tagged as cheaters keep that status; only private_since tells that they can't be
     * read. Private players who go missing stay private, so their trophies stay hidden.
     *
     * @param 'account_id'|'online_id' $column
     */
    private function markAsUnreadable(
        PlayerStatus $status,
        string $column,
        string $value,
        string $queueOnlineId,
    ): void {
        // private_since must be assigned before status: MySQL uses the new value of a column
        // that was assigned earlier in the same statement.
        $query = $this->database->prepare(
            "UPDATE player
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
            WHERE {$column} = :value"
        );
        $query->bindValue(':private_status', PlayerStatus::PRIVATE_PROFILE->value, PDO::PARAM_INT);
        $query->bindValue(':missing_status', PlayerStatus::UNAVAILABLE->value, PDO::PARAM_INT);
        $query->bindValue(':status', $status->value, PDO::PARAM_INT);
        $query->bindValue(':kept_flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $query->bindValue(':kept_private_status', PlayerStatus::PRIVATE_PROFILE->value, PDO::PARAM_INT);
        $query->bindValue(':value', $value, PDO::PARAM_STR);
        $query->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $query->execute();

        $query = $this->database->prepare('DELETE FROM player_queue WHERE online_id = :online_id');
        $query->bindValue(':online_id', $queueOnlineId, PDO::PARAM_STR);
        $query->execute();

        $this->deleteIfUnreadableForTooLong($column, $value);
    }

    /**
     * Private profiles are checked monthly and missing accounts daily, so a player is only
     * deleted after several checks in a row could not read the profile, the last one just now.
     *
     * @param 'account_id'|'online_id' $column
     */
    private function deleteIfUnreadableForTooLong(string $column, string $value): void
    {
        $query = $this->database->prepare(
            "SELECT account_id, private_since, NOW() AS checked_at
            FROM player
            WHERE {$column} = :value AND `status` IN (:private_status, :missing_status, :flagged_status)"
        );
        $query->bindValue(':value', $value, PDO::PARAM_STR);
        $query->bindValue(':missing_status', PlayerStatus::UNAVAILABLE->value, PDO::PARAM_INT);
        $query->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $query->bindValue(':private_status', PlayerStatus::PRIVATE_PROFILE->value, PDO::PARAM_INT);
        $query->execute();

        /** @var array{account_id: int|string, private_since: string, checked_at: string}|false $player */
        $player = $query->fetch(PDO::FETCH_ASSOC);

        if ($player === false) {
            return;
        }

        $deleteFrom = new DateTimeImmutable($player['private_since'])->modify(self::PRIVATE_RETENTION);

        if (new DateTimeImmutable($player['checked_at']) < $deleteFrom) {
            return;
        }

        $accountId = (string) $player['account_id'];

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
     * @param TrophyUser $user
     */
    public function resolveTrophySummaryLevel(object $user, int $workerId): PlayerScanTrophySummaryAccessResult
    {
        $access = $this->fetchTrophySummaryLevel($user, $workerId);

        if (!$access->isAccessible()) {
            return $access;
        }

        try {
            // Kept outside the privacy detection: a database error must not look like a private profile.
            $this->endPrivateRetention((string) $user->accountId());
        } catch (PDOException $exception) {
            $this->logger->log('Could not end the private retention period: ' . $exception->getMessage());
            $this->pauseBeforeRetryingScan(
                $workerId,
                'Encountered a problem while scanning. Waiting 1 minute before retrying.'
            );

            return PlayerScanTrophySummaryAccessResult::abortScan();
        }

        return $access;
    }

    /**
     * @param TrophyUser $user
     */
    private function fetchTrophySummaryLevel(object $user, int $workerId): PlayerScanTrophySummaryAccessResult
    {
        try {
            return PlayerScanTrophySummaryAccessResult::accessible((int) $user->trophySummary()->level());
        } catch (TypeError) {
            $this->pauseBeforeRetryingScan(
                $workerId,
                'Encountered a problem while scanning. Waiting 1 minute before retrying.'
            );

            return PlayerScanTrophySummaryAccessResult::abortScan();
        } catch (Exception) {
            $this->workerScanCoordinator->setWaitingScanProgress(
                $workerId,
                'Profile scan failed, waiting 1 minute before confirming privacy.'
            );
            ($this->sleeper)(60);

            try {
                return PlayerScanTrophySummaryAccessResult::accessible((int) $user->trophySummary()->level());
            } catch (TypeError) {
                $this->pauseBeforeRetryingScan(
                    $workerId,
                    'Encountered a problem while scanning. Waiting 1 minute before retrying.'
                );

                return PlayerScanTrophySummaryAccessResult::abortScan();
            } catch (Exception $exception) {
                if (PsnHttpExceptionClassifier::isTransient($exception)) {
                    // A timeout or a rejected worker token is not a private profile. Marking it as one
                    // would drop the player from the leaderboards until the next monthly retry.
                    $this->pauseBeforeRetryingScan(
                        $workerId,
                        'Encountered a problem while scanning. Waiting 1 minute before retrying.'
                    );

                    return PlayerScanTrophySummaryAccessResult::abortScan();
                }

                $this->markAsPrivateByAccountId((string) $user->accountId(), (string) $user->onlineId());

                return PlayerScanTrophySummaryAccessResult::privateProfile();
            }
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

    private function pauseBeforeRetryingScan(int $workerId, string $message): void
    {
        $this->workerScanCoordinator->setWaitingScanProgress($workerId, $message);
        ($this->sleeper)(60);
    }
}
