<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\ChangelogEntryType;
use PSN100\TrophyHistoryRecorder;
use PSN100\TrophyMergeService;

/**
 * Applies post-catalog side effects after trophy rows are synchronized during player scans.
 *
 * Encapsulates history recording, automatic merge triggers, and changelog insertion that
 * were previously embedded in PlayerScanTitleCatalogSynchronizer.
 */
final readonly class PlayerScanCatalogSideEffects
{
    public function __construct(
        private PDO $database,
        private ?TrophyHistoryRecorder $historyRecorder = null,
        private ?PlayerScanNewTitleMergeHandler $newTitleMergeHandler = null,
    ) {
    }

    public function applyAfterCatalogSync(
        string $npCommunicationId,
        bool $titleDataChanged,
        bool $groupDataChanged,
        bool $trophyDataChanged,
        bool $isNewTitle,
        bool $newTrophies,
    ): void {
        $catalogChanged = $titleDataChanged || $groupDataChanged || $trophyDataChanged;
        $titleId = $catalogChanged || $newTrophies ? $this->findTrophyTitleId($npCommunicationId) : null;

        if ($catalogChanged && $titleId !== null) {
            $this->historyRecorder()->recordByTitleId($titleId);
        }

        if ($isNewTitle) {
            $this->newTitleMergeHandler()->handleNewTitle($npCommunicationId);
        }

        if ($newTrophies && $titleId !== null) {
            $this->insertGameVersionChangelog($titleId);
        }
    }

    private function findTrophyTitleId(string $npCommunicationId): ?int
    {
        $query = $this->database->prepare(
            'SELECT id FROM trophy_title WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $id = $query->fetchColumn();

        if ($id === false) {
            return null;
        }

        return (int) $id;
    }

    private function insertGameVersionChangelog(int $titleId): void
    {
        $query = $this->database->prepare(
            'INSERT INTO `psn100_change` (`change_type`, `param_1`) VALUES (:change_type, :param_1)'
        );
        $query->bindValue(':change_type', ChangelogEntryType::GAME_VERSION->value, PDO::PARAM_STR);
        $query->bindValue(':param_1', $titleId, PDO::PARAM_INT);
        $query->execute();
    }

    private function historyRecorder(): TrophyHistoryRecorder
    {
        return $this->historyRecorder ?? new TrophyHistoryRecorder($this->database);
    }

    private function newTitleMergeHandler(): PlayerScanNewTitleMergeHandler
    {
        return $this->newTitleMergeHandler
            ?? new AutomaticTrophyTitleMergeService($this->database, new TrophyMergeService($this->database));
    }
}
