<?php

declare(strict_types=1);

namespace PSN100\Cron;

use Exception;
use PDO;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use Throwable;
use TypeError;

/**
 * Fetches and synchronizes a player's trophy titles during a worker scan.
 *
 * Encapsulates the per-title iteration, retry guards, and stale-game cleanup that
 * were previously embedded in ThirtyMinuteCronJob.
 */
final readonly class PlayerScanTrophyTitleLoop
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private PlayerScanMissingGameConfirmer $missingGameConfirmer;

    public function __construct(
        private PDO $database,
        private Psn100Logger $logger,
        private WorkerScanCoordinator $workerScanCoordinator,
        private PlayerScanTitleMetadataHelper $titleMetadataHelper,
        private PlayerScanTitleCatalogSynchronizer $titleCatalogSynchronizer,
        private PlayerScanTrophyProgressSynchronizer $trophyProgressSynchronizer,
        private PlayerScanStaleGameDeletionService $staleGameDeletionService,
        private PlayerScanCompletionService $scanCompletionService,
        private PlayerScanTrophyTitleRefresher $trophyTitleRefresher,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
        $this->missingGameConfirmer = new PlayerScanMissingGameConfirmer($sleeper);
    }

    /**
     * @param PsnClient $client
     * @param TrophyUser $user
     * @param array<string, mixed> $player
     * @param array<string, mixed> $worker
     * @param callable(): PsnClient $verificationClientFactory
     * @param array<string, bool> $missingTrophyTitleRetry
     * @param array<string, bool> $trophyTitleCountRetry
     * @param array<string, bool> $invalidTitleDateRetry
     */
    public function processAccessibleTrophyTitles(
        object $client,
        callable $verificationClientFactory,
        object $user,
        array $player,
        array $worker,
        string $onlineId,
        string &$recheck,
        array &$missingTrophyTitleRetry,
        array &$trophyTitleCountRetry,
        array &$invalidTitleDateRetry,
    ): PlayerScanTrophyTitleLoopResult {
        try {
            $totalTrophiesStart = $this->fetchTotalEarnedTrophies($user);
        } catch (TypeError | Exception $exception) {
            // An error status, a network failure or an unusable answer; treat like other
            // PSN fetch retries.
            return $this->retryAfterTransientTrophySummaryFailure(
                $exception,
                (int) $worker['id'],
                $onlineId,
                $recheck,
                $missingTrophyTitleRetry,
                $trophyTitleCountRetry,
                $invalidTitleDateRetry,
            );
        }

        $query = $this->database->prepare("SELECT np_communication_id,
                last_updated_date
            FROM   trophy_title_player
            WHERE  account_id = :account_id AND np_communication_id LIKE 'N%'");
        $query->bindValue(':account_id', (string) $user->accountId(), PDO::PARAM_STR);
        $query->execute();
        $gameLastUpdatedDate = $query->fetchAll(PDO::FETCH_KEY_PAIR);

        $this->workerScanCoordinator->setWaitingScanProgress(
            (int) $worker['id'],
            sprintf('Fetching game list for %s.', $onlineId)
        );

        $trophyTitleFetchCompleted = false;
        try {
            $trophyTitles = iterator_to_array($user->trophyTitles(), false);
        } catch (TypeError) {
            // A failed fetch is not a clean confirmation of missing titles, so reset
            // deletion/retry guards before asking the worker to try again.
            $this->clearTitleListRetryState(
                $onlineId,
                $missingTrophyTitleRetry,
                $trophyTitleCountRetry,
                $invalidTitleDateRetry,
            );
            // Keep the outer recheck second-pass guard armed for the next real scan.
            $recheck = '';
            ($this->sleeper)(5);

            return PlayerScanTrophyTitleLoopResult::continueLoop();
        } catch (Exception) {
            // Transient PSN/network failures (e.g. cURL error 18 during paginated
            // trophyTitles fetches) should retry instead of crashing the worker.
            return $this->retryAfterTransientGameListFailure(
                (int) $worker['id'],
                $onlineId,
                $recheck,
                $missingTrophyTitleRetry,
                $trophyTitleCountRetry,
                $invalidTitleDateRetry,
            );
        }

        $trophyTitleFetchCompleted = true;
        $psnGameCount = count($trophyTitles);
        $localGameCount = count($gameLastUpdatedDate);
        $gameCountDelta = $psnGameCount - $localGameCount;

        if ($gameCountDelta <= -50) {
            if (!($trophyTitleCountRetry[$onlineId] ?? false)) {
                $trophyTitleCountRetry[$onlineId] = true;

                $this->workerScanCoordinator->setWaitingScanProgress(
                    (int) $worker['id'],
                    'Trophy title count lower than expected. Waiting 1 minute before retrying.'
                );

                ($this->sleeper)(60 * 1);
                $recheck = '';

                return PlayerScanTrophyTitleLoopResult::continueLoop();
            }
        }

        usort(
            $trophyTitles,
            function ($left, $right): int {
                $leftTimestamp = strtotime($left->lastUpdatedDateTime());
                $rightTimestamp = strtotime($right->lastUpdatedDateTime());

                if ($leftTimestamp === false || $rightTimestamp === false) {
                    return strcmp($left->lastUpdatedDateTime(), $right->lastUpdatedDateTime());
                }

                return $leftTimestamp <=> $rightTimestamp;
            }
        );

        $scanStartIndex = $this->determineScanStartIndex($trophyTitles, $gameLastUpdatedDate);
        $totalGamesToProcess = max(0, count($trophyTitles) - $scanStartIndex);
        $currentScanPosition = 0;
        $scannedGames = [];
        $restartScan = false;
        $verificationClient = null;

        foreach ($trophyTitles as $index => $trophyTitle) {
            $npid = $trophyTitle->npCommunicationId();
            $scannedGames[] = $npid;

            if ($index < $scanStartIndex) {
                continue;
            }

            $titleName = ((string) $trophyTitle->name()) |> trim(...);
            $trophyTitle = $this->trophyTitleRefresher->ensureTrophyTitleIcon(
                $user,
                $trophyTitle,
                (string) $player['online_id']
            );

            if ($trophyTitle === null) {
                $this->logger->log(sprintf(
                    'Restarting scan of player %s: the PlayStation API returned no icon for game "%s" (%s).',
                    (string) $player['online_id'],
                    $titleName === '' ? $npid : $titleName,
                    $npid
                ));
                $restartScan = true;

                break;
            }

            $trophyTitle = $this->trophyTitleRefresher->ensureOwnTitleData(
                $user,
                $trophyTitle,
                (string) $player['online_id']
            );
            $trophyTitle = $this->trophyTitleRefresher->ensureValidTrophyTitleLastUpdatedDate(
                $user,
                $trophyTitle,
                (string) $player['online_id']
            );

            if ($trophyTitle === null) {
                if (
                    $this->titleMetadataHelper->shouldRetryInvalidTitleLastUpdatedDate(
                        $invalidTitleDateRetry,
                        $onlineId,
                        $npid
                    )
                ) {
                    $this->titleMetadataHelper->markInvalidTitleLastUpdatedDateRetried(
                        $invalidTitleDateRetry,
                        $onlineId,
                        $npid
                    );

                    $this->logger->log(sprintf(
                        'Unable to fetch a valid last updated date for %s on title %s. Waiting 1 minute before '
                        . 'retrying.',
                        (string) $player['online_id'],
                        $npid
                    ));
                    $this->trophyTitleRefresher->pauseBeforeRetryingInvalidApiResponse((int) $worker['id'], $onlineId);
                    $restartScan = true;

                    break;
                }

                $this->handleInvalidTitleLastUpdatedDateResponse(
                    $player,
                    (int) $worker['id'],
                    $npid
                );

                return PlayerScanTrophyTitleLoopResult::continueLoop();
            }

            if ($totalGamesToProcess > 0) {
                $currentScanPosition++;
                $this->workerScanCoordinator->setWorkerScanProgress(
                    (int) $worker['id'],
                    [
                        'current' => $currentScanPosition,
                        'total' => $totalGamesToProcess,
                        'title' => $trophyTitle->name(),
                        'npCommunicationId' => $npid,
                    ]
                );
            }

            if (
                isset($gameLastUpdatedDate[$npid])
                && $this->titleMetadataHelper->gameTimestampsMatch(
                    $trophyTitle->lastUpdatedDateTime(),
                    $gameLastUpdatedDate[$npid]
                )
            ) {
                continue;
            }

            try {
                $verificationClient ??= $verificationClientFactory();
            } catch (Throwable) {
                $this->workerScanCoordinator->setWaitingScanProgress(
                    (int) $worker['id'],
                    'No different verification worker is available. Waiting 1 minute before retrying.'
                );
                ($this->sleeper)(60);
                $restartScan = true;

                break;
            }

            $catalogSyncResult = $this->titleCatalogSynchronizer->synchronizeCatalog(
                $trophyTitle,
                $client,
                $verificationClient,
            );
            if ($catalogSyncResult->restartScan) {
                $this->workerScanCoordinator->setWaitingScanProgress(
                    (int) $worker['id'],
                    'Trophy catalog verification failed. Waiting 1 minute before retrying.'
                );
                ($this->sleeper)(60);
                $restartScan = true;

                break;
            }

            $this->trophyProgressSynchronizer->synchronizeTrophyProgress(
                $user,
                $trophyTitle,
                $npid,
                $catalogSyncResult->newTrophies,
                $catalogSyncResult->mergeParentsToRecompute,
            );
        }

        if ($restartScan) {
            $recheck = '';

            return PlayerScanTrophyTitleLoopResult::continueLoop();
        }

        try {
            $totalTrophiesEnd = $this->fetchTotalEarnedTrophies($user);
        } catch (TypeError | Exception $exception) {
            // End-of-scan trophy summary can fail in the same ways as earlier PSN fetches.
            return $this->retryAfterTransientTrophySummaryFailure(
                $exception,
                (int) $worker['id'],
                $onlineId,
                $recheck,
                $missingTrophyTitleRetry,
                $trophyTitleCountRetry,
                $invalidTitleDateRetry,
            );
        }

        if ($totalTrophiesStart !== $totalTrophiesEnd) {
            $recheck = '';

            return PlayerScanTrophyTitleLoopResult::continueLoop();
        }

        $ourGameCount = $this->staleGameDeletionService->countLocalGames((string) $user->accountId());

        $scanReachedEnd = $currentScanPosition === $totalGamesToProcess;
        $scanCompletedCleanly = $trophyTitleFetchCompleted
            && $scanReachedEnd
            && !$restartScan
            && $recheck === '';

        $missingGames = $this->staleGameDeletionService->findMissingGames(
            (string) $user->accountId(),
            $scannedGames
        );

        if (
            $missingGames !== []
            && !$this->staleGameDeletionService->shouldSuppressDeletionForIncompleteScan(
                $psnGameCount - $ourGameCount,
                $scanCompletedCleanly,
            )
        ) {
            $this->workerScanCoordinator->setWaitingScanProgress(
                (int) $worker['id'],
                'Checking for up to 1 minute that games missing from the game list are really deleted.'
            );

            try {
                $deletedGames = $this->missingGameConfirmer->confirm(
                    $user,
                    static fn (): object => $verificationClient ?? $verificationClientFactory(),
                    $missingGames,
                );
            } catch (TypeError | Exception) {
                // Without every answer nothing is confirmed, so keep the games and scan again.
                return $this->retryAfterTransientGameListFailure(
                    (int) $worker['id'],
                    $onlineId,
                    $recheck,
                    $missingTrophyTitleRetry,
                    $trophyTitleCountRetry,
                    $invalidTitleDateRetry,
                );
            }

            $this->staleGameDeletionService->deleteGames((string) $user->accountId(), $deletedGames);
        } elseif (
            $this->staleGameDeletionService->shouldRetryWhenSonyReturnsNoGames(
                (int) $psnGameCount,
                $ourGameCount
            )
        ) {
            if (!($missingTrophyTitleRetry[$onlineId] ?? false)) {
                $missingTrophyTitleRetry[$onlineId] = true;

                $this->workerScanCoordinator->setWaitingScanProgress(
                    (int) $worker['id'],
                    'No trophy titles returned. Waiting 1 minute before retrying.'
                );

                ($this->sleeper)(60 * 1);
                $recheck = '';

                return PlayerScanTrophyTitleLoopResult::continueLoop();
            }

            $this->logger->log(sprintf(
                'Skipped deleting missing games for %s (%s) because no trophy titles were returned.',
                (string) $player['online_id'],
                (string) $user->accountId()
            ));
        }

        $completionResult = $this->scanCompletionService->recalculatePlayerTrophyStatsAndStatus(
            (string) $user->accountId(),
            $totalTrophiesStart,
            $recheck,
        );

        if ($completionResult->shouldContinueScan()) {
            return PlayerScanTrophyTitleLoopResult::continueLoop();
        }

        return PlayerScanTrophyTitleLoopResult::proceedToFinalize();
    }

    /**
     * @param TrophyUser $user
     */
    private function fetchTotalEarnedTrophies(object $user): int
    {
        $trophySummary = $user->trophySummary();

        return $trophySummary->platinum()
            + $trophySummary->gold()
            + $trophySummary->silver()
            + $trophySummary->bronze();
    }

    /**
     * @param array<string, bool> $missingTrophyTitleRetry
     * @param array<string, bool> $trophyTitleCountRetry
     * @param array<string, bool> $invalidTitleDateRetry
     */
    private function retryAfterTransientTrophySummaryFailure(
        Throwable $exception,
        int $workerId,
        string $onlineId,
        string &$recheck,
        array &$missingTrophyTitleRetry,
        array &$trophyTitleCountRetry,
        array &$invalidTitleDateRetry,
    ): PlayerScanTrophyTitleLoopResult {
        // This is a transient failure, so we don't want to log it as an error.
        // $this->logger->log(sprintf(
        //     'Failed to fetch trophy summary for %s: %s. Waiting 5 seconds before retrying.',
        //     $onlineId,
        //     $exception->getMessage()
        // ));
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            'Encountered a problem while fetching trophy summary. Waiting 5 seconds before retrying.'
        );
        $this->clearTitleListRetryState(
            $onlineId,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );
        $recheck = '';
        ($this->sleeper)(5);

        return PlayerScanTrophyTitleLoopResult::continueLoop();
    }

    /**
     * @param array<string, bool> $missingTrophyTitleRetry
     * @param array<string, bool> $trophyTitleCountRetry
     * @param array<string, bool> $invalidTitleDateRetry
     */
    private function retryAfterTransientGameListFailure(
        int $workerId,
        string $onlineId,
        string &$recheck,
        array &$missingTrophyTitleRetry,
        array &$trophyTitleCountRetry,
        array &$invalidTitleDateRetry,
    ): PlayerScanTrophyTitleLoopResult {
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            'Encountered a problem while fetching game list. Waiting 5 seconds before retrying.'
        );
        $this->clearTitleListRetryState(
            $onlineId,
            $missingTrophyTitleRetry,
            $trophyTitleCountRetry,
            $invalidTitleDateRetry,
        );
        // Keep the outer recheck second-pass guard armed for the next real scan.
        $recheck = '';
        ($this->sleeper)(5);

        return PlayerScanTrophyTitleLoopResult::continueLoop();
    }

    /**
     * @param array<int, UserTrophyTitle> $trophyTitles
     * @param array<string, string> $gameLastUpdatedDate
     */
    public function determineScanStartIndex(array $trophyTitles, array $gameLastUpdatedDate): int
    {
        $index = array_find_key(
            $trophyTitles,
            /** @param UserTrophyTitle $trophyTitle */
            function (object $trophyTitle) use ($gameLastUpdatedDate): bool {
                $npid = $trophyTitle->npCommunicationId();

                if (!isset($gameLastUpdatedDate[$npid])) {
                    return true;
                }

                return !$this->titleMetadataHelper->gameTimestampsMatch(
                    $trophyTitle->lastUpdatedDateTime(),
                    $gameLastUpdatedDate[$npid]
                );
            }
        );

        return $index !== null ? (int) $index : count($trophyTitles);
    }

    /**
     * @param array<string, mixed> $player
     */
    private function handleInvalidTitleLastUpdatedDateResponse(
        array $player,
        int $workerId,
        string $npCommunicationId
    ): void {
        $this->logger->log(
            sprintf(
                'Failed to scan %s because trophy title %s still has an invalid last updated date after retrying.',
                (string) ($player['online_id'] ?? ''),
                $npCommunicationId
            )
        );

        $this->workerScanCoordinator->deferPlayerScanAfterFailure($player, $workerId);
    }

    /**
     * @param array<string, bool> $missingTrophyTitleRetry
     * @param array<string, bool> $trophyTitleCountRetry
     * @param array<string, bool> $invalidTitleDateRetry
     */
    private function clearTitleListRetryState(
        string $onlineId,
        array &$missingTrophyTitleRetry,
        array &$trophyTitleCountRetry,
        array &$invalidTitleDateRetry,
    ): void {
        unset($missingTrophyTitleRetry[$onlineId]);
        unset($trophyTitleCountRetry[$onlineId]);
        $this->titleMetadataHelper->clearInvalidTitleDateRetriesForPlayer($invalidTitleDateRetry, $onlineId);
    }
}
