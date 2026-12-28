<?php

declare(strict_types=1);

namespace PSN100\Cron;

use DateTimeImmutable;
use Error;
use PDO;
use PSN100\PlayerOptOutService;
use PSN100\PlayerStatus;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\UserProfile;
use PSN100\PsnHttpExceptionClassifier;
use Throwable;

/**
 * Checks players tagged as cheaters for an opt-out and for a private or missing profile.
 *
 * Their profile and trophies are never updated, but the rules on the privacy page apply to
 * them too. The tag itself outlives a deletion (see DeletePlayerService).
 */
final readonly class FlaggedPlayerChecker
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private const int MAX_INVALID_API_RESPONSE_ATTEMPTS = 2;

    /** Players are due a month after last_updated_date, so this makes them due tomorrow. */
    private const string DUE_TOMORROW = '-1 month +1 day';

    private PlayerOptOutService $optOutService;
    private PsnNotFoundConfirmer $notFoundConfirmer;

    public function __construct(
        private PDO $database,
        private WorkerScanCoordinator $workerScanCoordinator,
        private PlayerScanProfileSynchronizer $profileSynchronizer,
        private PlayerScanPrivacyService $privacyService,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
        ?PlayerOptOutService $optOutService = null,
    ) {
        $this->optOutService = $optOutService ?? new PlayerOptOutService($database);
        $this->notFoundConfirmer = new PsnNotFoundConfirmer($sleeper);
    }

    #[\NoDiscard]
    public function isFlagged(string $accountId): bool
    {
        $query = $this->database->prepare('SELECT `status` FROM player WHERE account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
        $status = $query->fetchColumn();

        return $status !== false && PlayerStatus::fromValue((int) $status)->isFlagged();
    }

    public function check(
        PsnClient $client,
        string $accountId,
        string $onlineId,
        int $workerId,
        int $attempt = 1,
    ): void {
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            sprintf('Checking the profile of %s.', $onlineId)
        );

        try {
            $user = $this->notFoundConfirmer->request(static fn (): UserProfile => $client->userProfile($accountId));
        } catch (PsnNotFoundException) {
            $this->privacyService->markAsMissing($accountId, $onlineId);
            $this->workerScanCoordinator->releaseWorkerFromCurrentScan($workerId);

            return;
        } catch (Throwable $exception) {
            $this->pauseBeforeRetrying($workerId);

            if ($exception instanceof Error || PsnHttpExceptionClassifier::isUnusableAnswer($exception)) {
                if ($attempt < self::MAX_INVALID_API_RESPONSE_ATTEMPTS) {
                    $this->check($client, $accountId, $onlineId, $workerId, $attempt + 1);
                } else {
                    $this->finishCheck($accountId, $onlineId, $workerId, self::DUE_TOMORROW);
                }
            } elseif (!PsnHttpExceptionClassifier::isTransient($exception)) {
                // Try again next month, or this player would be picked over and over.
                $this->finishCheck($accountId, $onlineId, $workerId);
            }

            return;
        }

        if ($this->optOutService->mustNotBeListed($accountId, $user->aboutMe())) {
            $this->profileSynchronizer->optOutPlayer($accountId, [$onlineId], $workerId);

            return;
        }

        $trophyUser = $client->user($accountId, $user->onlineId());

        if ($this->privacyService->resolveTrophySummaryLevel($trophyUser, $workerId)->shouldAbortScan()) {
            return;
        }

        $this->finishCheck($accountId, $onlineId, $workerId);
    }

    private function pauseBeforeRetrying(int $workerId): void
    {
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            'Encountered a problem while scanning. Waiting 1 minute before retrying.'
        );
        ($this->sleeper)(60);
    }

    /**
     * @param string $offset Moves the stored check date, and with it the next check.
     */
    private function finishCheck(string $accountId, string $onlineId, int $workerId, string $offset = '+0 days'): void
    {
        $query = $this->database->prepare('SELECT NOW()');
        $query->execute();
        $checkedAt = new DateTimeImmutable((string) $query->fetchColumn())->modify($offset);

        $query = $this->database->prepare(
            'UPDATE player SET last_updated_date = :checked_at WHERE account_id = :account_id'
        );
        $query->bindValue(':checked_at', $checkedAt->format('Y-m-d H:i:s'), PDO::PARAM_STR);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        $query = $this->database->prepare('DELETE FROM player_queue WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $this->workerScanCoordinator->releaseWorkerFromCurrentScan($workerId);
    }
}
