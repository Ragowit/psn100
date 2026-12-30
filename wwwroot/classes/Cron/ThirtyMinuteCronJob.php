<?php

declare(strict_types=1);

namespace PSN100\Cron;

use Exception;
use PDO;
use PSN100\Admin\PlayStationWorkerAuthenticator;
use PSN100\Admin\WorkerService;
use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\Catalog\CatalogUpdater;
use PSN100\Catalog\TitleFetcher;
use PSN100\CheatDetection\CheatCheckRunner;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\DatabaseLockConflict;
use PSN100\Image\ImageDownloader;
use PSN100\PlayerCountryCode;
use PSN100\PlayStation\CurlPsnHttpTransport;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnLogin;
use PSN100\PlayStation\PsnHttpTransport;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\PsnUnauthorizedException;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use PSN100\TrophyMergeService;
use TypeError;

final readonly class ThirtyMinuteCronJob implements CronJobInterface
{
    /** The rate limit is said to be counted over 15 minutes. */
    private const int MAX_RATE_LIMIT_WAIT_SECONDS = 900;

    /** Shorter waits are not worth a message on the worker page. */
    private const int REPORTED_WAIT_SECONDS = 10;

    private WorkerScanCoordinator $workerScanCoordinator;
    private PlayStationWorkerAuthenticator $workerAuthenticator;
    private CronWorkerLoginSession $workerLoginSession;
    private PlayerScanQueueSelector $playerScanQueueSelector;
    private PlayerScanTitleMetadataHelper $titleMetadataHelper;
    private PlayerScanProfileSynchronizer $profileSynchronizer;
    private PlayerScanCompletionService $scanCompletionService;
    private PlayerScanPrivacyService $privacyService;
    private FlaggedPlayerChecker $flaggedPlayerChecker;
    private PlayerScanTrophyTitleLoop $trophyTitleLoop;
    private CheatCheckRunner $cheatCheckRunner;
    private CodeChangeWatcher $codeChangeWatcher;

    /**
     * Shared by all scans, so the connection stays open from one player to the next. The verification worker
     * gets its own, so its answers do not come over the connection they are compared with.
     */
    private PsnHttpTransport $psnTransport;

    public function __construct(PDO $database, private int $workerId)
    {
        $logger = new Psn100Logger($database);
        $imageDownloader = new ImageDownloader();

        $this->workerScanCoordinator = new WorkerScanCoordinator($database);
        $this->workerAuthenticator = PlayStationWorkerAuthenticator::fromWorkerService(
            new WorkerService($database),
            static function (int $workerId, string $message) use ($logger): void {
                $logger->log(sprintf('Failed to persist refresh token for worker %d: %s', $workerId, $message));
            },
        );
        $this->workerLoginSession = new CronWorkerLoginSession(
            $database,
            $this->workerAuthenticator,
            $this->workerScanCoordinator,
            $logger,
        );
        $this->playerScanQueueSelector = new PlayerScanQueueSelector($database);
        $this->titleMetadataHelper = new PlayerScanTitleMetadataHelper();
        $this->profileSynchronizer = new PlayerScanProfileSynchronizer(
            $database,
            $this->workerScanCoordinator,
            new PlayerAvatarSynchronizer($database, $imageDownloader),
        );
        $this->scanCompletionService = new PlayerScanCompletionService($database);
        $this->privacyService = new PlayerScanPrivacyService($database, $this->workerScanCoordinator);
        $this->flaggedPlayerChecker = new FlaggedPlayerChecker(
            $database,
            $this->workerScanCoordinator,
            $this->profileSynchronizer,
            $this->privacyService,
        );
        $this->trophyTitleLoop = new PlayerScanTrophyTitleLoop(
            $database,
            $logger,
            $this->workerScanCoordinator,
            $this->titleMetadataHelper,
            new PlayerScanTitleCatalogSynchronizer(
                new TitleFetcher(),
                CatalogUpdater::fromDatabase($database, $logger->log(...), $imageDownloader),
                new AutomaticTrophyTitleMergeService($database, new TrophyMergeService($database)),
                $logger,
            ),
            new PlayerScanTrophyProgressSynchronizer(
                new TrophyCalculator($database),
                $logger,
                new PlayerEarnedTrophyPersister($database, $this->titleMetadataHelper),
            ),
            new PlayerScanStaleGameDeletionService($database),
            $this->scanCompletionService,
            new PlayerScanTrophyTitleRefresher($logger, $this->titleMetadataHelper, $this->workerScanCoordinator),
        );
        $this->cheatCheckRunner = CheatCheckRunner::forService(new CheatFlagService($database, $logger), $logger);
        $this->codeChangeWatcher = CodeChangeWatcher::forApplicationCode();
        $this->psnTransport = new CurlPsnHttpTransport();
    }

    #[\Override]
    public function run(): void
    {
        $recheck = "";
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
            $worker = $loginResult['worker'];
            $client = $this->createClient($loginResult['login'], (int) $worker['id'], $this->psnTransport);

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

            $user = $client->user($profileUser->accountId(), $profileUser->onlineId());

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
                            $client,
                            fn (): PsnClient => $this->createClient(
                                $this->workerAuthenticator->authenticateWithDifferentWorker((int) $worker['id']),
                                (int) $worker['id'],
                            ),
                            $user,
                            $player,
                            $worker,
                            $onlineId,
                            $recheck,
                            $missingTrophyTitleRetry,
                            $trophyTitleCountRetry,
                            $invalidTitleDateRetry,
                        );

                        if ($loopResult->shouldContinueLoop()) {
                            continue;
                        }
                    }

                    $this->scanCompletionService->updateRarityPointsForActivePlayer((string) $user->accountId());
                    $this->cheatCheckRunner->run((int) $user->accountId(), $onlineId);

                    $this->scanCompletionService->finalizeSuccessfulScan(
                        (string) $user->accountId(),
                        $user->onlineId(),
                    );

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
                unset($missingTrophyTitleRetry[$onlineId]);
                unset($trophyTitleCountRetry[$onlineId]);
                $this->titleMetadataHelper->clearInvalidTitleDateRetriesForPlayer($invalidTitleDateRetry, $onlineId);

                continue;
            } catch (PsnUnauthorizedException $exception) {
                sleep(2);
                $recheck = '';
                unset($missingTrophyTitleRetry[$onlineId]);
                unset($trophyTitleCountRetry[$onlineId]);
                $this->titleMetadataHelper->clearInvalidTitleDateRetriesForPlayer($invalidTitleDateRetry, $onlineId);

                continue;
            } catch (TypeError | Exception $exception) {
                // Transient PSN/network failures (e.g. cURL transfer errors) should
                // back off and keep the worker alive instead of terminating the cron job.
                // A TypeError here means an answer that we did not expect.
                // Lock wait timeouts and deadlocks usually clear quickly, so retry sooner
                // than other errors.
                $isQuickDbRetry = DatabaseLockConflict::matches($exception);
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
     */
    private function createClient(
        PsnLogin $login,
        int $workerId,
        ?PsnHttpTransport $transport = null,
    ): PsnClient {
        return PsnClient::fromLogin(
            $login,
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
}
