<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\CheatDetection\PlayerCheatFlagRepository;
use PSN100\PlayerOptOutService;
use PSN100\PlayerRepository;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\UserProfile;

/**
 * Brings a player's row up to date with their profile. New players get their row here.
 */
final readonly class PlayerScanProfileSynchronizer
{
    private PlayerScanQueue $queue;
    private PlayerCountryResolver $countryResolver;
    private PlayerRepository $playerRepository;
    private PlayerCheatFlagRepository $cheatFlagRepository;
    private PlayerOptOutService $optOutService;

    public function __construct(
        PDO $database,
        private ScanWorkerStatus $status,
        private PlayerAvatarSynchronizer $avatarSynchronizer,
    ) {
        $this->queue = new PlayerScanQueue($database);
        $this->countryResolver = new PlayerCountryResolver($database);
        $this->playerRepository = new PlayerRepository($database);
        $this->cheatFlagRepository = new PlayerCheatFlagRepository($database);
        $this->optOutService = new PlayerOptOutService($database);
    }

    /**
     * @param string $scannedOnlineId The name that the player was picked by, which may be an old one.
     * @return bool False when the player has been opted out in the meantime.
     * @throws RestartScanException
     */
    public function synchronizeProfile(PsnClient $client, string $scannedOnlineId, UserProfile $profile): bool
    {
        if (strcasecmp($profile->onlineId(), $scannedOnlineId) !== 0) {
            $this->changeName($scannedOnlineId, $profile->onlineId());
        }

        $this->playerRepository->upsertFromPsnProfile(
            $profile->accountId(),
            $profile->onlineId(),
            $this->countryResolver->resolve($client, $profile),
            $this->avatarSynchronizer->synchronizeFromPsnUser($profile),
            $profile->hasPlus(),
            $profile->aboutMe(),
        );
        $this->cheatFlagRepository->restoreFlag($profile->accountId());
        $this->optOutService->completeOptIn($profile->accountId(), $profile->aboutMe());

        // An admin may have opted the player out while the avatar was downloaded. The row that was just saved would
        // bring them back.
        if ($this->optOutService->mustNotBeListed($profile->accountId(), $profile->aboutMe())) {
            $this->optOutService->optOut($profile->accountId());

            return false;
        }

        return true;
    }

    /**
     * Both the queue and the workers know the player by name.
     */
    private function changeName(string $onlineId, string $newOnlineId): void
    {
        $this->queue->rename($onlineId, $newOnlineId);

        if (!$this->status->reservePlayer($newOnlineId)) {
            throw new RestartScanException(sprintf('Another worker is already scanning %s.', $newOnlineId), 5);
        }
    }
}
