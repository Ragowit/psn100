<?php

declare(strict_types=1);

namespace PSN100\Cron;

use Exception;
use PDO;
use PSN100\CheatDetection\PlayerCheatFlagRepository;
use PSN100\ImageHashCalculator;
use PSN100\PlayerCountryCode;
use PSN100\PlayerOptOutService;
use PSN100\PlayerRepository;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\UserProfile;
use PSN100\PsnHttpExceptionClassifier;
use RuntimeException;
use Throwable;

/**
 * Resolves PSN profile data and upserts player rows during scans.
 *
 * Encapsulates profile lookup, country resolution, and player persistence that were
 * previously embedded in ThirtyMinuteCronJob.
 */
final readonly class PlayerScanProfileSynchronizer
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private const int MAX_INVALID_API_RESPONSE_ATTEMPTS = 2;

    private PlayerAvatarSynchronizer $avatarSynchronizer;
    private PlayerCountryResolver $countryResolver;
    private PlayerScanPrivacyService $privacyService;
    private PlayerRepository $playerRepository;
    private PlayerOptOutService $optOutService;
    private PlayerCheatFlagRepository $cheatFlagRepository;
    private PsnNotFoundConfirmer $notFoundConfirmer;

    public function __construct(
        private PDO $database,
        private WorkerScanCoordinator $workerScanCoordinator,
        ?PlayerAvatarSynchronizer $avatarSynchronizer = null,
        ?PlayerCountryResolver $countryResolver = null,
        ?PlayerScanPrivacyService $privacyService = null,
        ?PlayerRepository $playerRepository = null,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
        ?PlayerOptOutService $optOutService = null,
        ?PlayerCheatFlagRepository $cheatFlagRepository = null,
    ) {
        $this->avatarSynchronizer = $avatarSynchronizer ?? new PlayerAvatarSynchronizer(
            $database,
            new ImageHashCalculator(),
        );
        $this->countryResolver = $countryResolver ?? new PlayerCountryResolver($database);
        $this->privacyService = $privacyService ?? new PlayerScanPrivacyService(
            $database,
            $workerScanCoordinator,
        );
        $this->playerRepository = $playerRepository ?? new PlayerRepository($database);
        $this->optOutService = $optOutService ?? new PlayerOptOutService($database);
        $this->cheatFlagRepository = $cheatFlagRepository ?? new PlayerCheatFlagRepository($database);
        $this->notFoundConfirmer = new PsnNotFoundConfirmer($sleeper);
    }

    /**
     * @param array<string, mixed> $player
     */
    public function synchronizeProfile(
        PsnClient $client,
        array $player,
        int $workerId,
        string $displayOnlineId,
    ): PlayerScanProfileSyncResult {
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            sprintf('Updating profile data for %s.', $displayOnlineId)
        );

        $resolved = $this->resolvePlayerForScan($client, $player, $workerId, $displayOnlineId);

        if ($resolved->shouldSkipPlayer()) {
            return $resolved;
        }

        $user = $resolved->user;
        $country = PlayerCountryCode::orUnknown($resolved->country);

        if ($user === null) {
            return PlayerScanProfileSyncResult::skipPlayer();
        }

        $accountId = $user->accountId();
        $aboutMe = $user->aboutMe();

        if ($this->optOutService->mustNotBeListed($accountId, $aboutMe)) {
            $this->optOutPlayer($accountId, [$displayOnlineId, $user->onlineId()], $workerId);

            return PlayerScanProfileSyncResult::skipPlayer();
        }

        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            sprintf('Updating avatar for %s.', $displayOnlineId)
        );

        $avatarFilename = $this->avatarSynchronizer->synchronizeFromPsnUser($user);
        $this->playerRepository->upsertFromPsnProfile(
            $accountId,
            $user->onlineId(),
            $country,
            $avatarFilename,
            $user->hasPlus(),
            $aboutMe,
        );
        $this->cheatFlagRepository->restoreFlag($accountId);
        $this->optOutService->completeOptIn($accountId, $aboutMe);

        // An admin may have opted the player out while the avatar was fetched; the row written
        // above would then bring them back.
        if ($this->optOutService->mustNotBeListed($accountId, $aboutMe)) {
            $this->optOutPlayer($accountId, [$displayOnlineId, $user->onlineId()], $workerId);

            return PlayerScanProfileSyncResult::skipPlayer();
        }

        return PlayerScanProfileSyncResult::success($resolved->player, $user, $country);
    }

    /**
     * Runs on every scan of an opted-out player, not only the first, so it also finishes a
     * removal that failed halfway or was undone by a restored backup.
     *
     * @param list<string> $onlineIds Names the player may be queued under.
     */
    public function optOutPlayer(string $accountId, array $onlineIds, int $workerId): void
    {
        try {
            $this->optOutService->optOut($accountId);
        } catch (RuntimeException) {
            // Most likely a lock timeout. The player is still queued or due, so a later round retries.
            $this->workerScanCoordinator->setWaitingScanProgress(
                $workerId,
                'Encountered a problem while scanning. Waiting 1 minute before retrying.'
            );
            ($this->sleeper)(60);

            return;
        }

        $query = $this->database->prepare('DELETE FROM player_queue WHERE online_id = :online_id');

        foreach (array_unique($onlineIds) as $onlineId) {
            $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
            $query->execute();
        }

        // The worker row holds the name of the player being scanned.
        $this->workerScanCoordinator->releaseWorkerFromCurrentScan($workerId);
    }

    /**
     * @param array<string, mixed> $profile
     */
    public function determineResolvedOnlineId(array $profile, string $fallbackOnlineId): string
    {
        $currentOnlineId = $profile['currentOnlineId'] ?? null;
        if (is_string($currentOnlineId) && $currentOnlineId !== '') {
            return $currentOnlineId;
        }

        $onlineId = $profile['onlineId'] ?? null;
        if (is_string($onlineId) && $onlineId !== '') {
            return $onlineId;
        }

        return $fallbackOnlineId;
    }

    #[\NoDiscard]
    public function normalizeAccountIdValue(mixed $accountId): ?string
    {
        if (is_int($accountId)) {
            return (string) $accountId;
        }

        if (is_string($accountId)) {
            $trimmed = trim($accountId);

            if ($trimmed === '') {
                return null;
            }

            return ctype_digit($trimmed) ? $trimmed : null;
        }

        if (is_float($accountId)) {
            if (!is_finite($accountId) || floor($accountId) !== $accountId) {
                return null;
            }

            $asString = sprintf('%.0f', $accountId);

            return ctype_digit($asString) ? $asString : null;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $player
     */
    private function resolvePlayerForScan(
        PsnClient $client,
        array $player,
        int $workerId,
        string $displayOnlineId,
    ): PlayerScanProfileSyncResult {
        for ($attempt = 1; $attempt <= self::MAX_INVALID_API_RESPONSE_ATTEMPTS; $attempt++) {
            try {
                $originalOnlineId = (string) $player['online_id'];
                $existingAccountId = $this->normalizeAccountIdValue($player['account_id'] ?? null);
                $profileLookup = $this->lookupPlayerProfile(
                    $client,
                    $originalOnlineId,
                    $existingAccountId !== null,
                );
                $country = PlayerCountryCode::Unknown->value;

                if ($profileLookup !== null) {
                    $profile = $profileLookup['profile'] ?? null;

                    if (!is_array($profile)) {
                        $this->privacyService->markAsPrivateByOnlineId($originalOnlineId);

                        return PlayerScanProfileSyncResult::skipPlayer();
                    }

                    $profileAccountId = $profile['accountId'] ?? null;

                    if (!is_string($profileAccountId) || $profileAccountId === '') {
                        $this->privacyService->markAsPrivateByOnlineId($originalOnlineId);

                        return PlayerScanProfileSyncResult::skipPlayer();
                    }

                    $resolvedOnlineId = $this->determineResolvedOnlineId($profile, $originalOnlineId);

                    if ($resolvedOnlineId !== '' && strcasecmp($resolvedOnlineId, $originalOnlineId) !== 0) {
                        $this->updateQueuedOnlineId($workerId, $originalOnlineId, $resolvedOnlineId);
                        $player['online_id'] = $resolvedOnlineId;
                    } else {
                        $player['online_id'] = $originalOnlineId;
                    }

                    $player['account_id'] = $profileAccountId;
                    $user = $this->requestUserProfile($client, $profileAccountId);

                    $country = $this->countryResolver->resolveCountry(
                        $profileAccountId,
                        $this->countryResolver->extractCountryFromNpId($profile['npId'] ?? null),
                    );
                } else {
                    if ($existingAccountId === null) {
                        $this->privacyService->markAsPrivateByOnlineId($originalOnlineId);

                        return PlayerScanProfileSyncResult::skipPlayer();
                    }

                    $player['account_id'] = $existingAccountId;
                    $user = $this->requestUserProfile($client, $existingAccountId);

                    $resolvedOnlineId = $user->onlineId();

                    if ($resolvedOnlineId !== '' && strcasecmp($resolvedOnlineId, $originalOnlineId) !== 0) {
                        $this->updateQueuedOnlineId($workerId, $originalOnlineId, $resolvedOnlineId);
                        $player['online_id'] = $resolvedOnlineId;
                    } else {
                        $player['online_id'] = $originalOnlineId;
                    }

                    $country = $this->countryResolver->resolveCountry($existingAccountId);
                }

                if (strcasecmp($player['online_id'], $user->onlineId()) !== 0) {
                    $this->updateQueuedOnlineId($workerId, (string) $player['online_id'], $user->onlineId());
                    $player['online_id'] = $user->onlineId();
                }

                return PlayerScanProfileSyncResult::success($player, $user, $country);
            } catch (Throwable $exception) {
                if (!$exception instanceof Exception || PsnHttpExceptionClassifier::isUnusableAnswer($exception)) {
                    if ($attempt < self::MAX_INVALID_API_RESPONSE_ATTEMPTS) {
                        $this->pauseBeforeRetryingInvalidApiResponse($workerId, $displayOnlineId);

                        continue;
                    }

                    // Not logged: it is noisy and not actionable. The scan is deferred and retried later.
                    $this->workerScanCoordinator->deferPlayerScanAfterFailure($player, $workerId);

                    return PlayerScanProfileSyncResult::skipPlayer();
                }

                if (PsnHttpExceptionClassifier::isTransient($exception)) {
                    // PSN could not be reached, so nothing is known about this player. Keep the queue
                    // entry; the next round logs in again and picks the same player.
                    $this->workerScanCoordinator->setWaitingScanProgress(
                        $workerId,
                        'Could not reach the PlayStation API. Waiting 1 minute before retrying.'
                    );
                    ($this->sleeper)(60);

                    return PlayerScanProfileSyncResult::skipPlayer();
                }

                $this->handlePlayerNotFoundDuringProfileSync($player, $exception);

                return PlayerScanProfileSyncResult::skipPlayer();
            }
        }

        return PlayerScanProfileSyncResult::skipPlayer();
    }

    private function requestUserProfile(PsnClient $client, string $accountId): UserProfile
    {
        return $this->notFoundConfirmer->request(static fn (): UserProfile => $client->userProfile($accountId));
    }

    /**
     * @param bool $accountIsKnown The account is asked for next when the name is not found, so the
     *                             name only has to be confirmed when there is no account to ask for.
     * @return array<array-key, mixed>|null
     */
    private function lookupPlayerProfile(PsnClient $client, string $onlineId, bool $accountIsKnown): ?array
    {
        $request = static fn (): array => $client->profileByOnlineId($onlineId);

        try {
            return $accountIsKnown ? $request() : $this->notFoundConfirmer->request($request);
        } catch (PsnNotFoundException) {
            return null;
        }
    }

    private function updateQueuedOnlineId(int $workerId, string $previousOnlineId, string $newOnlineId): void
    {
        $query = $this->database->prepare(
            'UPDATE player_queue SET online_id = :online_id_new WHERE online_id = :online_id_old'
        );
        $query->bindValue(':online_id_new', $newOnlineId, PDO::PARAM_STR);
        $query->bindValue(':online_id_old', $previousOnlineId, PDO::PARAM_STR);
        $query->execute();

        $query = $this->database->prepare(
            'UPDATE setting SET scanning = :scanning, scan_progress = NULL WHERE id = :worker_id'
        );
        $query->bindValue(':scanning', $newOnlineId, PDO::PARAM_STR);
        $query->bindValue(':worker_id', $workerId, PDO::PARAM_INT);
        $query->execute();
    }

    /**
     * @param array<string, mixed> $player
     */
    private function handlePlayerNotFoundDuringProfileSync(array $player, Exception $exception): void
    {
        $query = $this->database->prepare('DELETE FROM player_queue WHERE online_id = :online_id');
        $query->bindValue(':online_id', $player['online_id'], PDO::PARAM_STR);
        $query->execute();

        if ($exception instanceof PsnNotFoundException) {
            // The name alone is not enough when the account is known: another player may still be
            // stored under it, and must not be marked, or even deleted, in place of this one.
            $lookedUpAccountId = $this->normalizeAccountIdValue($player['account_id'] ?? null);
            $column = $lookedUpAccountId === null ? 'online_id' : 'account_id';
            $query = $this->database->prepare("SELECT account_id FROM player WHERE {$column} = :value");
            $query->bindValue(':value', $lookedUpAccountId ?? $player['online_id'], PDO::PARAM_STR);
            $query->execute();
            $accountId = $query->fetchColumn();

            if ($accountId) {
                $this->privacyService->markAsMissing((string) $accountId, (string) $player['online_id']);
            } else {
                // If another player is stored under the name, only move their next scan forward, or
                // they would be picked over and over.
                $query = $this->database->prepare(
                    'UPDATE player SET last_updated_date = NOW() WHERE online_id = :online_id'
                );
                $query->bindValue(':online_id', $player['online_id'], PDO::PARAM_STR);
                $query->execute();
            }
        }
    }

    private function pauseBeforeRetryingInvalidApiResponse(int $workerId, string $onlineId): void
    {
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            sprintf(
                'Encountered an invalid response from the PlayStation API while scanning %s. Waiting 1 minute before '
                . 'retrying.',
                $onlineId
            )
        );

        ($this->sleeper)(60);
    }
}
