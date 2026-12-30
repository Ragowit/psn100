<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\UserTrophy;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;

/**
 * Fetches what a player has earned of a title, and saves it with the totals of the title and of the merged titles it
 * is a part of.
 */
final readonly class PlayerScanTrophyProgressSynchronizer
{
    /** Seconds to wait before each new attempt. */
    private const array RETRY_DELAYS = [2, 4, 8, 16];

    private PlayerEarnedTrophyPersister $earnedTrophyPersister;
    private TrophyCalculator $trophyCalculator;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(PDO $database, private Psn100Logger $logger, private \Closure $sleeper)
    {
        $this->earnedTrophyPersister = new PlayerEarnedTrophyPersister($database);
        $this->trophyCalculator = new TrophyCalculator($database);
    }

    /**
     * Sony sometimes answers 404 for a title that is in the player's list.
     *
     * @return list<UserTrophy>
     */
    public function fetchTrophies(UserTrophyTitle $title): array
    {
        foreach (self::RETRY_DELAYS as $delay) {
            try {
                return $title->trophies();
            } catch (PsnNotFoundException) {
                ($this->sleeper)($delay);
            }
        }

        try {
            return $title->trophies();
        } catch (PsnNotFoundException $exception) {
            $this->logger->log(sprintf(
                'Fetching trophies for %s (%s) failed with %s after %d attempts.',
                $title->name(),
                $title->npCommunicationId(),
                $exception->getMessage(),
                count(self::RETRY_DELAYS) + 1
            ));

            throw $exception;
        }
    }

    /**
     * @param list<UserTrophy> $trophies
     */
    public function saveTrophies(
        string $npCommunicationId,
        string $accountId,
        array $trophies,
        string $lastUpdatedDate,
    ): void {
        $this->earnedTrophyPersister->persistTrophies($npCommunicationId, $accountId, $trophies);
        $this->trophyCalculator->recalculateScannedTitle($npCommunicationId, $accountId, $lastUpdatedDate);
    }
}
