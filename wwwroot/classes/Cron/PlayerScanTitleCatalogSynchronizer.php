<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\Catalog\CatalogUpdater;
use PSN100\Catalog\StoredTitle;
use PSN100\Catalog\TitleFetcher;
use PSN100\Catalog\UnusableTitleException;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\UserTrophy;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use Throwable;

/**
 * Brings the catalog up to date with a title that a player has. The player's trophies need its rows.
 *
 * The title's entry in the player's list comes from a single request, and Sony sometimes fills it with another
 * game's data. Nothing from it is therefore saved.
 */
final readonly class PlayerScanTitleCatalogSynchronizer
{
    public function __construct(
        private PDO $database,
        private TitleFetcher $titleFetcher,
        private CatalogUpdater $catalogUpdater,
        private AutomaticTrophyTitleMergeService $mergeService,
        private Psn100Logger $logger,
    ) {
    }

    /**
     * Leaves Sony alone when the title was compared within a day and the player has nothing new. A popular game would
     * otherwise be fetched again for everyone who has played it.
     *
     * @param list<UserTrophy> $trophies the player's progress on every trophy in the title
     * @param \Closure(): PsnClient $verificationClient
     * @return bool False when the catalog lacks something of the title and Sony's data could not be verified, so the
     *     scan has to start over.
     */
    public function synchronizeCatalog(
        UserTrophyTitle $trophyTitle,
        array $trophies,
        PsnClient $client,
        \Closure $verificationClient,
    ): bool {
        $stored = StoredTitle::load($this->database, $trophyTitle->npCommunicationId());
        $hasEverything = $stored->covers($trophyTitle, $trophies);

        if ($hasEverything && $stored->isRecentlyVerified()) {
            return true;
        }

        try {
            $title = $this->titleFetcher->fetchVerified(
                $client,
                $verificationClient(),
                $trophyTitle->npCommunicationId(),
                $trophyTitle->npServiceName()
            );
        } catch (UnusableTitleException $exception) {
            $this->logger->log(
                ($hasEverything ? 'Leaving a title as it is. ' : 'Restarting a scan. ') . $exception->getMessage()
            );

            return $hasEverything;
        } catch (PsnException) {
            // Happens every so often, and a line about each of them would only fill the log.
            return $hasEverything;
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
