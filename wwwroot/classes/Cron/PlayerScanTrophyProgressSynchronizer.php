<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use RuntimeException;

/**
 * Fetches earned trophy progress for one title during player scans and recalculates
 * player aggregates for the title, its groups, and any merge parents.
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
        private AutomaticTrophyTitleMergeService $automaticTrophyTitleMergeService,
    ) {
    }

    /**
     * @param TrophyUser $user
     * @param UserTrophyTitle $trophyTitle
     * @param list<string> $mergeParentsToRecompute
     */
    public function synchronizeTrophyProgress(
        object $user,
        object $trophyTitle,
        string $npCommunicationId,
        bool $newTrophies,
        array $mergeParentsToRecompute,
    ): void {
        // One request for the whole title. Sony leaves out which group a trophy belongs to, but the
        // catalog has just been synchronized and a trophy id is unique within its title.
        $trophies = $this->retryNotFound(
            fn (): array => $trophyTitle->trophies(),
            sprintf('Fetching trophies for %s (%s)', $trophyTitle->name(), $npCommunicationId)
        );
        $groupIds = $this->fetchGroupIdsByTrophyId($npCommunicationId);
        $playedGroupIds = [];

        foreach ($trophies as $trophy) {
            $groupId = $groupIds[$trophy->id()] ?? null;
            $trophyEarned = $trophy->earned();
            $progress = $trophy->progress();

            if ($groupId !== null) {
                $playedGroupIds[$groupId] = $groupId;
            }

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

        foreach ($playedGroupIds as $groupId) {
            $this->trophyCalculator->recalculateTrophyGroup(
                $npCommunicationId,
                $groupId,
                (string) $user->accountId()
            );
        }

        $this->trophyCalculator->recalculateTrophyTitle(
            $npCommunicationId,
            $trophyTitle->lastUpdatedDateTime(),
            $newTrophies,
            (string) $user->accountId(),
            false
        );

        $query = $this->database->prepare("SELECT DISTINCT parent_np_communication_id,
                                                parent_group_id
                            FROM   trophy_merge
                            WHERE  child_np_communication_id = :child_np_communication_id ");
        $query->bindValue(':child_np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
        while ($row = $query->fetch()) {
            $this->trophyCalculator->recalculateTrophyGroup(
                $row['parent_np_communication_id'],
                $row['parent_group_id'],
                (string) $user->accountId()
            );
            $this->trophyCalculator->recalculateTrophyTitle(
                $row['parent_np_communication_id'],
                $trophyTitle->lastUpdatedDateTime(),
                false,
                (string) $user->accountId(),
                true
            );
        }

        foreach ($mergeParentsToRecompute as $mergeParent) {
            $this->automaticTrophyTitleMergeService->recomputeMergeProgressByParent($mergeParent);
        }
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
