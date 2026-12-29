<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use RuntimeException;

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
        private PDO $database,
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
        // One request for the whole title. Sony leaves out which group a trophy belongs to, but the
        // catalog has just been synchronized and a trophy id is unique within its title.
        $trophies = $this->retryNotFound(
            fn (): array => $trophyTitle->trophies(),
            sprintf('Fetching trophies for %s (%s)', $trophyTitle->name(), $npCommunicationId)
        );
        $groupIds = $this->fetchGroupIdsByTrophyId($npCommunicationId);

        foreach ($trophies as $trophy) {
            $groupId = $groupIds[$trophy->id()] ?? null;
            $trophyEarned = $trophy->earned();
            $progress = $trophy->progress();

            if (!$trophyEarned && ($progress === '' || (int) $progress <= 0)) {
                continue;
            }

            if ($groupId === null) {
                throw new RuntimeException(sprintf(
                    'Trophy %s/%d does not exist; sync the title before its earned trophies.',
                    $npCommunicationId,
                    $trophy->id()
                ));
            }

            $this->earnedTrophyPersister->persistEarnedTrophy(
                $npCommunicationId,
                $groupId,
                $trophy->id(),
                (string) $user->accountId(),
                $trophyEarned,
                $progress,
                $trophy->earnedDateTime(),
            );
        }

        $this->trophyCalculator->recalculateScannedTitle(
            $npCommunicationId,
            (string) $user->accountId(),
            $trophyTitle->lastUpdatedDateTime(),
        );
    }

    /**
     * @return array<int, string>
     */
    private function fetchGroupIdsByTrophyId(string $npCommunicationId): array
    {
        $query = $this->database->prepare(
            'SELECT order_id, group_id FROM trophy WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $groupIds = [];
        while (is_array($row = $query->fetch(PDO::FETCH_ASSOC))) {
            $groupIds[(int) $row['order_id']] = (string) $row['group_id'];
        }

        return $groupIds;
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
