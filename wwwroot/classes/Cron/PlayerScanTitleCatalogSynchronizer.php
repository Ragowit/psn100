<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\Catalog\CatalogUpdater;
use PSN100\Catalog\TitleFetcher;
use PSN100\Catalog\UnusableTitleException;
use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnInvalidResponseException;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use Throwable;

/**
 * Brings the catalog up to date with a title that a player has. The player's trophies need its rows.
 *
 * The title's entry in the player's list comes from a single request, and Sony sometimes fills it with another
 * game's data. Nothing but the ids is therefore used from it.
 */
final readonly class PlayerScanTitleCatalogSynchronizer
{
    public function __construct(
        private TitleFetcher $titleFetcher,
        private CatalogUpdater $catalogUpdater,
        private AutomaticTrophyTitleMergeService $mergeService,
        private Psn100Logger $logger,
    ) {
    }

    /**
     * @return bool False when Sony's data could not be verified, so the scan has to start over.
     */
    public function synchronizeCatalog(
        UserTrophyTitle $trophyTitle,
        PsnClient $client,
        PsnClient $verificationClient,
    ): bool {
        try {
            $title = $this->titleFetcher->fetchVerified(
                $client,
                $verificationClient,
                $trophyTitle->npCommunicationId(),
                $trophyTitle->npServiceName()
            );
        } catch (UnusableTitleException $exception) {
            $this->logger->log('Restarting a scan. ' . $exception->getMessage());

            return false;
        } catch (PsnApiException | PsnConnectionException | PsnInvalidResponseException) {
            // Happens every so often, and a line about each of them would only fill the log.
            return false;
        }

        if ($this->catalogUpdater->update($title)->isNewTitle()) {
            $this->mergeNewTitle($title->npCommunicationId);
        }

        return true;
    }

    /**
     * The title is saved, so whatever goes wrong here must not stop the scan.
     */
    private function mergeNewTitle(string $npCommunicationId): void
    {
        try {
            $this->mergeService->handleNewTitle($npCommunicationId);
        } catch (Throwable $exception) {
            $this->logger->log(sprintf(
                'Unable to merge the new title %s with other versions of the game: %s',
                $npCommunicationId,
                $exception->getMessage()
            ));
        }
    }
}
