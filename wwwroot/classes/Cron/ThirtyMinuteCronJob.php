<?php

declare(strict_types=1);

namespace PSN100\Cron;

use Exception;
use PDO;
use PDOException;
use PSN100\Admin\PlayStationWorkerAuthenticator;
use PSN100\Admin\WorkerService;
use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\CheatDetection\CheatCheckRunner;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\ImageHashCalculator;
use PSN100\PlayerCountryCode;
use PSN100\PlayStation\CurlPsnHttpTransport;
use PSN100\PlayStation\PsnHttpTransport;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\PsnTrophyClient;
use PSN100\PlayStation\PsnUnauthorizedException;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use PSN100\TrophyHistoryRecorder;
use PSN100\TrophyMergeService;
use Throwable;
use Tustin\PlayStation\Client;
use TypeError;

final readonly class ThirtyMinuteCronJob implements CronJobInterface
{
    /** The rate limit is said to be counted over 15 minutes. */
    private const int MAX_RATE_LIMIT_WAIT_SECONDS = 900;

    /** Shorter waits are not worth a message on the worker page. */
    private const int REPORTED_WAIT_SECONDS = 10;

    private readonly AutomaticTrophyTitleMergeService $automaticTrophyTitleMergeService;

    private readonly ImageHashCalculator $imageHashCalculator;
    private readonly WorkerScanCoordinator $workerScanCoordinator;
    private readonly CronWorkerLoginSession $workerLoginSession;
    private readonly PlayerScanQueueSelector $playerScanQueueSelector;
    private readonly PlayStationWorkerAuthenticator $workerAuthenticator;
    private readonly PlayerScanTitleMetadataHelper $titleMetadataHelper;
    private readonly PlayerScanProfileSynchronizer $profileSynchronizer;
    private readonly PlayerScanCompletionService $scanCompletionService;
    private readonly PlayerEarnedTrophyPersister $earnedTrophyPersister;
    private readonly PlayerScanStaleGameDeletionService $staleGameDeletionService;
    private readonly PlayerScanTitleCatalogSynchronizer $titleCatalogSynchronizer;
    private readonly PlayerScanTrophyProgressSynchronizer $trophyProgressSynchronizer;
    private readonly PlayerScanPrivacyService $privacyService;
    private readonly PlayerScanTrophyTitleRefresher $trophyTitleRefresher;
    private readonly PlayerScanTrophyTitleLoop $trophyTitleLoop;
    private readonly FlaggedPlayerChecker $flaggedPlayerChecker;
    private readonly CheatCheckRunner $cheatCheckRunner;
    private readonly CodeChangeWatcher $codeChangeWatcher;
    private readonly PsnHttpTransport $trophyTransport;

    public function __construct(
        private PDO $database,
        private TrophyCalculator $trophyCalculator,
        private Psn100Logger $logger,
        private TrophyHistoryRecorder $historyRecorder,
        private int $workerId,
        ?AutomaticTrophyTitleMergeService $automaticTrophyTitleMergeService = null,
        ?ImageHashCalculator $imageHashCalculator = null,
        ?WorkerScanCoordinator $workerScanCoordinator = null,
        ?CronWorkerLoginSession $workerLoginSession = null,
        ?PlayerScanQueueSelector $playerScanQueueSelector = null,
        ?PlayStationWorkerAuthenticator $workerAuthenticator = null,
        ?PlayerScanTitleMetadataHelper $titleMetadataHelper = null,
        ?PlayerScanProfileSynchronizer $profileSynchronizer = null,
        ?PlayerScanCompletionService $scanCompletionService = null,
        ?PlayerEarnedTrophyPersister $earnedTrophyPersister = null,
        ?PlayerScanStaleGameDeletionService $staleGameDeletionService = null,
        ?PlayerScanTitleCatalogSynchronizer $titleCatalogSynchronizer = null,
        ?PlayerScanTrophyProgressSynchronizer $trophyProgressSynchronizer = null,
        ?PlayerScanPrivacyService $privacyService = null,
        ?PlayerScanTrophyTitleRefresher $trophyTitleRefresher = null,
        ?PlayerScanTrophyTitleLoop $trophyTitleLoop = null,
        ?CheatCheckRunner $cheatCheckRunner = null,
        ?CodeChangeWatcher $codeChangeWatcher = null,
        ?FlaggedPlayerChecker $flaggedPlayerChecker = null,
        ?PsnHttpTransport $trophyTransport = null,
    ) {
        $this->automaticTrophyTitleMergeService = $automaticTrophyTitleMergeService
            ?? new AutomaticTrophyTitleMergeService($database, new TrophyMergeService($database));
        $this->imageHashCalculator = $imageHashCalculator ?? new ImageHashCalculator();
        $this->workerScanCoordinator = $workerScanCoordinator ?? new WorkerScanCoordinator($database);
        $this->workerAuthenticator = $workerAuthenticator ?? PlayStationWorkerAuthenticator::fromWorkerService(
            new WorkerService($database),
            null,
            function (int $workerId, string $message) use ($logger): void {
                $logger->log(sprintf('Failed to persist refresh token for worker %d: %s', $workerId, $message));
            },
        );
        $this->workerLoginSession = $workerLoginSession ?? new CronWorkerLoginSession(
            $database,
            $this->workerAuthenticator,
            $this->workerScanCoordinator,
            $logger,
        );
        $this->playerScanQueueSelector = $playerScanQueueSelector ?? new PlayerScanQueueSelector($database);
        $this->titleMetadataHelper = $titleMetadataHelper ?? new PlayerScanTitleMetadataHelper();
        $this->profileSynchronizer = $profileSynchronizer ?? new PlayerScanProfileSynchronizer(
            $database,
            $this->workerScanCoordinator,
            new PlayerAvatarSynchronizer($database, $this->imageHashCalculator),
        );
        $this->scanCompletionService = $scanCompletionService ?? new PlayerScanCompletionService($database);
        $this->earnedTrophyPersister = $earnedTrophyPersister ?? new PlayerEarnedTrophyPersister(
            $database,
            $this->titleMetadataHelper,
        );
        $this->staleGameDeletionService = $staleGameDeletionService
            ?? new PlayerScanStaleGameDeletionService($database);
        $this->titleCatalogSynchronizer = $titleCatalogSynchronizer ?? new PlayerScanTitleCatalogSynchronizer(
            $database,
            $logger,
            catalogSideEffects: new PlayerScanCatalogSideEffects(
                $database,
                $historyRecorder,
                $this->automaticTrophyTitleMergeService,
            ),
        );
        $this->trophyProgressSynchronizer = $trophyProgressSynchronizer ?? new PlayerScanTrophyProgressSynchronizer(
            $database,
            $trophyCalculator,
            $logger,
            $this->earnedTrophyPersister,
            $this->automaticTrophyTitleMergeService,
        );
        $this->privacyService = $privacyService ?? new PlayerScanPrivacyService(
            $database,
            $this->workerScanCoordinator,
        );
        $this->flaggedPlayerChecker = $flaggedPlayerChecker ?? new FlaggedPlayerChecker(
            $database,
            $this->workerScanCoordinator,
            $this->profileSynchronizer,
            $this->privacyService,
        );
        $this->trophyTitleRefresher = $trophyTitleRefresher ?? new PlayerScanTrophyTitleRefresher(
            $logger,
            $this->titleMetadataHelper,
            $this->workerScanCoordinator,
        );
        $this->trophyTitleLoop = $trophyTitleLoop ?? new PlayerScanTrophyTitleLoop(
            $database,
            $logger,
            $this->workerScanCoordinator,
            $this->titleMetadataHelper,
            $this->titleCatalogSynchronizer,
            $this->trophyProgressSynchronizer,
            $this->staleGameDeletionService,
            $this->scanCompletionService,
            $this->trophyTitleRefresher,
        );
        $this->cheatCheckRunner = $cheatCheckRunner ?? CheatCheckRunner::forService(
            new CheatFlagService($database, $logger),
            $logger
        );
        $this->codeChangeWatcher = $codeChangeWatcher ?? CodeChangeWatcher::forApplicationCode();
        // Shared by all scans, so the connection stays open from one player to the next. The verification
        // worker gets its own, so its answers do not come over the connection they are compared with.
        $this->trophyTransport = $trophyTransport ?? new CurlPsnHttpTransport();
    }

    /**
     * Runs the cheat rules for a freshly scanned player. Transient database errors
     * are retried; other errors are logged and must not fail the scan itself.
     */
    private function checkPlayerForCheating(int $accountId, string $onlineId): void
    {
        $this->cheatCheckRunner->run($accountId, $onlineId);
    }

    #[\Override]
    public function run(): void
    {
        $recheck = "";
        $missingGameDeletionCheck = [];
        $missingTrophyTitleRetry = [];
        $trophyTitleCountRetry = [];
        $invalidTitleDateRetry = [];

        while (true) {
            // The worker keeps the classes it loaded at start-up. After an upload, finish here (between
            // players) so cron starts a fresh worker with the new code.
            if ($this->codeChangeWatcher->hasChanged()) {
                return;
            }

            $loginResult = $this->workerLoginSession->authenticate($this->workerId);
            $client = $loginResult['client'];
            $worker = $loginResult['worker'];
            $trophyClient = $this->createTrophyClient($client, (int) $worker['id'], $this->trophyTransport);

            try {
                $player = $this->playerScanQueueSelector->selectNextCandidate((int) $worker['id']);
                $player = $this->workerScanCoordinator->reservePlayerForScanning((int) $worker['id'], $player);
            } catch (Exception $e) {
                // Probably just an exception for "Integrity constraint violation: 1062 Duplicate entry
                // 'online_id' for key 'setting.scanning'" because another thread was faster then this one
                // Continue and try again!
                continue;
            }

            if ($player === null) {
                continue;
            }

            if ($recheck === $player['online_id']) {
                $recheck = '';
            } else {
                $recheck = $player['online_id'];
            }

            $onlineId = (string) $player['online_id'];
            $accountId = (string) ($player['account_id'] ?? '');

            if ($accountId !== '' && $this->flaggedPlayerChecker->isFlagged($accountId)) {
                $this->flaggedPlayerChecker->check(
                    $client,
                    $trophyClient,
                    $accountId,
                    $onlineId,
                    (int) $worker['id'],
                );

                continue;
            }

            $profileSyncResult = $this->profileSynchronizer->synchronizeProfile(
                $client,
                $player,
                (int) $worker['id'],
                $onlineId,
            );

            if ($profileSyncResult->shouldSkipPlayer()) {
                continue;
            }

            $player = $profileSyncResult->player;
            $profileUser = $profileSyncResult->user;
            $country = PlayerCountryCode::orUnknown($profileSyncResult->country);

            if ($profileUser === null) {
                continue;
            }

            $user = $trophyClient->user((string) $profileUser->accountId(), (string) $profileUser->onlineId());

            $trophySummaryAccess = $this->privacyService->resolveTrophySummaryLevel($user, (int) $worker['id']);

            if ($trophySummaryAccess->shouldAbortScan()) {
                // PSN answered oddly; the privacy service has already waited a minute. Log in again and
                // pick the next player instead of ending the worker, which left it idle until cron restarted it.
                continue;
            }

            $privateUser = $trophySummaryAccess->isPrivateProfile();
            $level = $trophySummaryAccess->isAccessible() ? $trophySummaryAccess->level : 0;

            try {
                if (!$privateUser) {
                    if ($level !== 0) {
                        // Do not hold database locks while the title loop performs PSN
                        // requests, image downloads, or its intentional retry sleeps.
                        // This also keeps live worker progress and diagnostics visible.
                        $loopResult = $this->trophyTitleLoop->processAccessibleTrophyTitles(
                            $trophyClient,
                            fn (): PsnTrophyClient => $this->createTrophyClient(
                                $this->workerAuthenticator->authenticateWithDifferentWorker((int) $worker['id']),
                                (int) $worker['id'],
                            ),
                            $user,
                            $player,
                            $worker,
                            $onlineId,
                            $recheck,
                            $missingGameDeletionCheck,
                            $missingTrophyTitleRetry,
                            $trophyTitleCountRetry,
                            $invalidTitleDateRetry,
                        );

                        if ($loopResult->shouldContinueLoop()) {
                            continue;
                        }
                    }

                    $this->scanCompletionService->updateRarityPointsForActivePlayer((string) $user->accountId());
                    $this->checkPlayerForCheating((int) $user->accountId(), $onlineId);

                    $this->scanCompletionService->finalizeSuccessfulScan(
                        (string) $user->accountId(),
                        $user->onlineId(),
                    );

                    unset($missingGameDeletionCheck[$onlineId]);
                    unset($missingTrophyTitleRetry[$onlineId]);
                    unset($trophyTitleCountRetry[$onlineId]);
                    $this->titleMetadataHelper->clearInvalidTitleDateRetriesForPlayer(
                        $invalidTitleDateRetry,
                        $onlineId
                    );
                }
            } catch (PsnNotFoundException $exception) {
                sleep(2);
                $recheck = '';
                unset($missingGameDeletionCheck[$onlineId]);
                unset($missingTrophyTitleRetry[$onlineId]);
                unset($trophyTitleCountRetry[$onlineId]);
                $this->titleMetadataHelper->clearInvalidTitleDateRetriesForPlayer($invalidTitleDateRetry, $onlineId);

                continue;
            } catch (PsnUnauthorizedException $exception) {
                sleep(2);
                $recheck = '';
                unset($missingGameDeletionCheck[$onlineId]);
                unset($missingTrophyTitleRetry[$onlineId]);
                unset($trophyTitleCountRetry[$onlineId]);
                $this->titleMetadataHelper->clearInvalidTitleDateRetriesForPlayer($invalidTitleDateRetry, $onlineId);

                continue;
            } catch (TypeError | Exception $exception) {
                // Transient PSN/network failures (e.g. Guzzle/cURL transfer errors) should
                // back off and keep the worker alive instead of terminating the cron job.
                // Guzzle's httpErrors middleware can also TypeError when a null response
                // reaches a ResponseInterface-typed onFulfilled handler after a network failure.
                // Lock wait timeouts and deadlocks usually clear quickly, so retry sooner
                // than other errors.
                $isQuickDbRetry = $this->isLockWaitTimeoutException($exception)
                    || $this->isDeadlockException($exception);
                $waitSeconds = $isQuickDbRetry ? 5 : 60;
                $waitDescription = $isQuickDbRetry ? '5 seconds' : '1 minute';

                // An error occurs every so often, so it will spam the logs if we log every single one. Instead,
                // we will just log the error to the worker scan progress so that it is visible in the UI.
                // $this->logger->log(sprintf(
                //     'Encountered a problem while scanning %s: %s. Waiting %s before retrying.',
                //     $onlineId,
                //     $exception->getMessage(),
                //     $waitDescription
                // ));
                $this->workerScanCoordinator->setWaitingScanProgress(
                    (int) $worker['id'],
                    sprintf(
                        'Encountered a problem while scanning. Waiting %s before retrying.',
                        $waitDescription
                    )
                );
                sleep($waitSeconds);
                $recheck = '';
                unset($missingGameDeletionCheck[$onlineId]);
                unset($missingTrophyTitleRetry[$onlineId]);
                unset($trophyTitleCountRetry[$onlineId]);
                $this->titleMetadataHelper->clearInvalidTitleDateRetriesForPlayer($invalidTitleDateRetry, $onlineId);

                continue;
            } finally {
                $this->workerScanCoordinator->setWorkerScanProgress((int) $worker['id'], null);
            }
        }
    }

    /**
     * Waits as long as Sony asks for when the rate limit is reached. Starting the scan over would
     * only add a login and more requests.
     *
     * @param Client $client
     */
    private function createTrophyClient(
        object $client,
        int $workerId,
        ?PsnHttpTransport $transport = null,
    ): PsnTrophyClient {
        return PsnTrophyClient::fromLogin(
            $client,
            $transport,
            function (int $seconds) use ($workerId): void {
                if ($seconds >= self::REPORTED_WAIT_SECONDS) {
                    $this->workerScanCoordinator->setWaitingScanProgress(
                        $workerId,
                        sprintf('The PlayStation API asked us to wait %d seconds.', $seconds)
                    );
                }

                sleep($seconds);
            },
            self::MAX_RATE_LIMIT_WAIT_SECONDS,
        );
    }

    private function isLockWaitTimeoutException(Throwable $exception): bool
    {
        if ($exception instanceof PDOException && (($exception->errorInfo[1] ?? null) === 1205)) {
            return true;
        }

        return str_contains($exception->getMessage(), 'Lock wait timeout exceeded');
    }

    private function isDeadlockException(Throwable $exception): bool
    {
        if ($exception instanceof PDOException) {
            if ($exception->getCode() === '40001' || (($exception->errorInfo[1] ?? null) === 1213)) {
                return true;
            }
        }

        return str_contains($exception->getMessage(), 'Deadlock found when trying to get lock');
    }
}
