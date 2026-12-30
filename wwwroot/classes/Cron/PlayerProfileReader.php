<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayerOptOutService;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\PsnPayload;
use PSN100\PlayStation\UserProfile;

/**
 * Reads the profile of the player whose turn it is.
 *
 * Players who are gone from Sony, don't want to be on the site, or can't be read are dealt with here. The scan only
 * goes on with the others.
 */
final readonly class PlayerProfileReader
{
    private PlayerScanQueue $queue;
    private PlayerOptOutService $optOutService;
    private PsnNotFoundConfirmer $notFoundConfirmer;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        PDO $database,
        private PlayerScanRetries $retries,
        private PlayerScanPrivacyService $privacyService,
        \Closure $sleeper,
    ) {
        $this->queue = new PlayerScanQueue($database);
        $this->optOutService = new PlayerOptOutService($database);
        $this->notFoundConfirmer = new PsnNotFoundConfirmer($sleeper);
    }

    /**
     * @return UserProfile|null Null when there is nothing more to do for the player.
     * @throws PsnException When the failure says nothing about the player.
     * @throws RestartScanException
     */
    public function read(PsnClient $client, PlayerToScan $player): ?UserProfile
    {
        try {
            // A player whom we know is asked for by the account, which stays the same when the name changes.
            $accountId = $player->accountId ?? $this->findAccountId($client, $player->onlineId);
            $profile = $this->notFoundConfirmer->request(static fn (): UserProfile => $client->userProfile($accountId));
        } catch (PsnNotFoundException) {
            if ($player->accountId === null) {
                $this->queue->remove($player->onlineId);
            } else {
                $this->privacyService->markAsMissing($player->accountId, $player->onlineId);
            }

            return null;
        } catch (PsnException $exception) {
            $this->handleFailure($player, $exception);

            return null;
        }

        if ($this->optOutService->mustNotBeListed($accountId, $profile->aboutMe())) {
            // On every scan of an opted-out player and not only the first one. It finishes a removal that failed
            // halfway, or that a restored backup has undone.
            $this->optOutService->optOut($accountId);
            $this->queue->remove($player->onlineId);

            return null;
        }

        return $profile;
    }

    private function findAccountId(PsnClient $client, string $onlineId): string
    {
        return $this->notFoundConfirmer->request(
            static fn (): string => new PsnPayload($client->profileByOnlineId($onlineId))
                ->requiredObject('profile')
                ->requiredString('accountId')
        );
    }

    /**
     * @throws PsnException
     * @throws RestartScanException
     */
    private function handleFailure(PlayerToScan $player, PsnException $exception): void
    {
        if ($exception->isUnusableAnswer()) {
            if ($this->retries->isFirst('profile')) {
                throw RestartScanException::afterInvalidAnswer($player->onlineId, $exception);
            }

            // Not logged: it happens every so often, and there is nothing to do about it.
            $this->queue->postpone($player->onlineId, $player->accountId);

            return;
        }

        if ($exception->isTransient()) {
            throw $exception;
        }

        // Sony refuses to answer, and will most likely do so for a while.
        $this->queue->finish($player->onlineId, $player->accountId);
    }
}
