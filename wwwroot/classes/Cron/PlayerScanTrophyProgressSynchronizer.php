<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;

/**
 * Fetches earned trophy progress for one title during player scans and recalculates the totals
 * of the title and any merge parents.
 *
 * Encapsulates per-title trophy progress synchronization that was previously embedded in
 * ThirtyMinuteCronJob.
 */
final readonly class PlayerScanTrophyProgressSynchronizer
{
    public function __construct(
        private TrophyCalculator $trophyCalculator,
        private Psn100Logger $logger,
        private PlayerEarnedTrophyPersister $earnedTrophyPersister,
    ) {
    }

    /**
     * @param TrophyUser $user
     * @param UserTrophyTitle $trophyTitle
     */
    public function synchronizeTrophyProgress(
        object $user,
        object $trophyTitle,
        string $npCommunicationId,
    ): void {
        $trophies = $this->retryNotFound(
            fn (): array => $trophyTitle->trophies(),
            sprintf('Fetching trophies for %s (%s)', $trophyTitle->name(), $npCommunicationId)
        );
        $accountId = (string) $user->accountId();

        $this->earnedTrophyPersister->persistTrophies($npCommunicationId, $accountId, $trophies);
        $this->trophyCalculator->recalculateScannedTitle(
            $npCommunicationId,
            $accountId,
            $trophyTitle->lastUpdatedDateTime(),
        );
    }

    /**
     * @template T
     * @param \Closure():T $operation
     * @return T
     */
    private function retryNotFound(\Closure $operation, string $description): mixed
    {
        $attempt = 0;
        $delay = 2;
        $maxAttempts = 5;

        while (true) {
            try {
                return $operation();
            } catch (PsnNotFoundException $exception) {
                $attempt++;

                if ($attempt >= $maxAttempts) {
                    $this->logger->log(sprintf(
                        '%s failed with %s after %d attempts. Aborting retries.',
                        $description,
                        $exception->getMessage(),
                        $attempt
                    ));

                    throw $exception;
                }

                sleep($delay);
                $delay = min($delay * 2, 60);
            }
        }
    }
}
