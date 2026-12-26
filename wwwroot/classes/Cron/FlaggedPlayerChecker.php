<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayerOptOutService;
use PSN100\PlayerStatus;
use PSN100\PsnHttpExceptionClassifier;
use Throwable;
use Tustin\PlayStation\Client;

/**
 * Checks players tagged as cheaters for an opt-out and for a private profile.
 *
 * Their profile and trophies are never updated, but the rules on the privacy page apply to
 * them too. The tag itself outlives a deletion (see DeletePlayerService).
 */
final readonly class FlaggedPlayerChecker
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private PlayerOptOutService $optOutService;

    public function __construct(
        private PDO $database,
        private WorkerScanCoordinator $workerScanCoordinator,
        private PlayerScanProfileSynchronizer $profileSynchronizer,
        private PlayerScanPrivacyService $privacyService,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
        ?PlayerOptOutService $optOutService = null,
    ) {
        $this->optOutService = $optOutService ?? new PlayerOptOutService($database);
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

    public function check(Client $client, string $accountId, string $onlineId, int $workerId): void
    {
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            sprintf('Checking the profile of %s.', $onlineId)
        );

        try {
            $user = $client->users()->find($accountId);
            $aboutMe = (string) $user->aboutMe();
        } catch (Throwable $exception) {
            $this->workerScanCoordinator->setWaitingScanProgress(
                $workerId,
                'Encountered a problem while scanning. Waiting 1 minute before retrying.'
            );
            ($this->sleeper)(60);

            if (!PsnHttpExceptionClassifier::isTransient($exception)) {
                // Banned and removed accounts end up here. Try again next month, or this player
                // would be picked over and over.
                $this->finishCheck($accountId, $onlineId, $workerId);
            }

            return;
        }

        if ($this->optOutService->mustNotBeListed($accountId, $aboutMe)) {
            $this->profileSynchronizer->optOutPlayer($accountId, [$onlineId], $workerId);

            return;
        }

        if ($this->privacyService->resolveTrophySummaryLevel($user, $workerId)->shouldAbortScan()) {
            return;
        }

        $this->finishCheck($accountId, $onlineId, $workerId);
    }

    private function finishCheck(string $accountId, string $onlineId, int $workerId): void
    {
        $query = $this->database->prepare(
            'UPDATE player SET last_updated_date = NOW() WHERE account_id = :account_id'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        $query = $this->database->prepare('DELETE FROM player_queue WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $this->workerScanCoordinator->releaseWorkerFromCurrentScan($workerId);
    }
}
