<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\Catalog\CatalogUpdater;
use PSN100\Catalog\TitleFetcher;
use PSN100\CheatDetection\CheatCheckRunner;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\CheatDetection\PlayerCheatFlagRepository;
use PSN100\DatabaseConnectionLoss;
use PSN100\DatabaseLockConflict;
use PSN100\Image\ImageDirectory;
use PSN100\Image\ImageDownloader;
use PSN100\PlayStation\CurlPsnHttpTransport;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\PsnHttpTransport;
use PSN100\Psn100Logger;
use PSN100\TrophyMergeService;
use Throwable;

/**
 * A scan worker. Scans one player after the other, for as long as the server runs.
 *
 * No locks are held while Sony is asked or the worker waits. Everything is saved bit by bit, so a scan can be
 * interrupted at any time and starts over with what is left.
 */
final readonly class ThirtyMinuteCronJob implements CronJobInterface
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private const \Closure DEFAULT_TRANSPORT_FACTORY = static function (): PsnHttpTransport {
        return new CurlPsnHttpTransport();
    };

    private Psn100Logger $logger;
    private ScanWorkerStatus $status;
    private ScanWorkerClients $clients;
    private PlayerScanRetries $retries;
    private PlayerScanQueue $queue;
    private PlayerScanQueueSelector $queueSelector;
    private PlayerProfileReader $profileReader;
    private PlayerCheatFlagRepository $cheatFlagRepository;
    private PlayerScanProfileSynchronizer $profileSynchronizer;
    private PlayerScanPrivacyService $privacyService;
    private PlayerTrophyScanner $trophyScanner;
    private PlayerScanCompletionService $completionService;
    private CheatCheckRunner $cheatCheckRunner;
    private CodeChangeWatcher $codeChangeWatcher;

    /**
     * @param \Closure(int): mixed $sleeper
     * @param \Closure(): PsnHttpTransport $transportFactory
     */
    public function __construct(
        PDO $database,
        private int $workerId,
        \Closure $sleeper = self::DEFAULT_SLEEPER,
        \Closure $transportFactory = self::DEFAULT_TRANSPORT_FACTORY,
        ImageDownloader $imageDownloader = new ImageDownloader(),
        ImageDirectory $images = new ImageDirectory(),
        ?CodeChangeWatcher $codeChangeWatcher = null,
    ) {
        $this->logger = new Psn100Logger($database);
        $this->status = new ScanWorkerStatus($database, $workerId, $sleeper);
        $this->clients = new ScanWorkerClients(
            $database,
            $workerId,
            $this->status,
            $this->logger,
            $sleeper,
            $transportFactory
        );
        $this->retries = new PlayerScanRetries();
        $this->queue = new PlayerScanQueue($database);
        $this->queueSelector = new PlayerScanQueueSelector($database);
        $this->privacyService = new PlayerScanPrivacyService($database, $this->retries);
        $this->profileReader = new PlayerProfileReader($database, $this->retries, $this->privacyService, $sleeper);
        $this->cheatFlagRepository = new PlayerCheatFlagRepository($database);
        $this->profileSynchronizer = new PlayerScanProfileSynchronizer(
            $database,
            $this->status,
            new PlayerAvatarSynchronizer($database, $imageDownloader, $images)
        );
        $this->trophyScanner = new PlayerTrophyScanner(
            $database,
            $this->status,
            $this->clients,
            $this->retries,
            new PlayerScanTitleCatalogSynchronizer(
                $database,
                new TitleFetcher($sleeper),
                CatalogUpdater::fromDatabase($database, $this->logger->log(...), $imageDownloader, $images),
                new AutomaticTrophyTitleMergeService($database, new TrophyMergeService($database)),
                $this->logger
            ),
            $sleeper
        );
        $this->completionService = new PlayerScanCompletionService($database);
        $this->cheatCheckRunner = CheatCheckRunner::forService(
            new CheatFlagService($database, $this->logger),
            $this->logger
        );
        $this->codeChangeWatcher = $codeChangeWatcher ?? CodeChangeWatcher::forApplicationCode();
    }

    /**
     * The worker keeps the classes that it loaded when it started. After an upload it stops here, between two players,
     * and cron starts a new one with the new code.
     */
    #[\Override]
    public function run(): void
    {
        while (!$this->codeChangeWatcher->hasChanged()) {
            $this->scanNextPlayer();
        }

        $this->status->releasePlayer();
    }

    public function scanNextPlayer(): void
    {
        $player = null;

        try {
            // Before a player is picked, because others should not have to wait for this worker's login problems.
            $client = $this->clients->client();
            $player = $this->queueSelector->selectNextCandidate($this->workerId);

            if ($player === null) {
                $this->status->releasePlayer();
                $this->status->waitBeforeRetrying('No player to scan.', 5);

                return;
            }

            if (!$this->status->reservePlayer($player->onlineId)) {
                // Another worker was faster.
                return;
            }

            $this->retries->beginPlayer($player->onlineId);
            $isScanned = $this->scan($client, $player);
            $this->retries->forget();

            if ($isScanned) {
                return;
            }

            $this->status->releasePlayer();
        } catch (RestartScanException $exception) {
            if ($exception->waitSeconds === 0) {
                // Nothing is wrong. The scan only has to look once more.
                return;
            }

            $this->status->waitBeforeRetrying($exception->getMessage(), $exception->waitSeconds);
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $player);
        }

        // The login may be the reason, for example when Sony has closed the worker's account.
        $this->clients->forgetLogins();
    }

    /**
     * @return bool False when Sony did not let us read the player, or when they don't want to be here.
     * @throws RestartScanException
     */
    private function scan(PsnClient $client, PlayerToScan $player): bool
    {
        $this->status->showMessage(sprintf('Reading the profile of %s.', $player->onlineId));
        $profile = $this->profileReader->read($client, $player);

        if ($profile === null) {
            return false;
        }

        $accountId = $profile->accountId();

        if ($this->cheatFlagRepository->isFlagged($accountId)) {
            return $this->checkCheater($client, $accountId, $player->onlineId);
        }

        if (!$this->profileSynchronizer->synchronizeProfile($client, $player->onlineId, $profile)) {
            return false;
        }

        $user = $client->user($accountId, $profile->onlineId());
        $summary = $this->privacyService->fetchTrophySummary($user);

        if ($summary === null || ($summary->level() !== 0 && !$this->trophyScanner->scan($client, $user, $summary))) {
            return false;
        }

        $this->completionService->updateRarityPointsForActivePlayer($accountId);
        $this->cheatCheckRunner->run((int) $accountId, $user->onlineId());
        $this->queue->finish($user->onlineId(), $accountId);

        return true;
    }

    /**
     * The profile and trophies of a cheater are never updated, but the rules on the privacy page apply to them too. An
     * opt-out has already been looked for.
     */
    private function checkCheater(PsnClient $client, string $accountId, string $onlineId): bool
    {
        if ($this->privacyService->fetchTrophySummary($client->user($accountId, $onlineId)) === null) {
            return false;
        }

        $this->queue->finish($onlineId, $accountId);

        return true;
    }

    /**
     * Keeps the worker going whatever happens. Only a lost database connection is for others to deal with, see
     * CronJobBootstrapper::runWithReconnect().
     */
    private function handleFailure(Throwable $exception, ?PlayerToScan $player): void
    {
        if (DatabaseConnectionLoss::isCause($exception)) {
            throw $exception;
        }

        $this->retries->forget();

        // Usually over at once, and nothing to act on.
        $isLockConflict = DatabaseLockConflict::matches($exception);

        // Sony's failures happen every so often, and would fill the log.
        if (!$isLockConflict && !$exception instanceof PsnException) {
            $this->logger->log(sprintf(
                'The scan of %s failed and starts over: %s in %s:%d: %s',
                $player->onlineId ?? 'the next player',
                $exception::class,
                basename($exception->getFile()),
                $exception->getLine(),
                $exception->getMessage()
            ));
        }

        $this->status->waitBeforeRetrying('Encountered a problem while scanning.', $isLockConflict ? 5 : 60);
    }
}
