<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\CheatDetection\CheatFindingRepository;
use PSN100\Igdb\IgdbSubmissionQueue;
use PSN100\Merge\VersionDifferenceFinder;
use PSN100\PsnpPlusClient;
use Throwable;

/**
 * Counts what waits for the admin, for the menu on the admin start page.
 */
final readonly class AdminPendingTaskService
{
    private PsnpPlusClient $psnpPlusClient;

    /**
     * @param PsnpPlusClient|null $psnpPlusClient Must not download anything, so that a slow PSNP+
     *     server can never delay the admin start page.
     */
    public function __construct(
        private PDO $database,
        ?PsnpPlusClient $psnpPlusClient = null,
    ) {
        $this->psnpPlusClient = $psnpPlusClient ?? new PsnpPlusClient(allowRemoteFetch: false);
    }

    /**
     * Returns null when the number is unknown. A failing count is written to the PHP error log
     * instead of being thrown, because the menu must stay usable when one source is broken.
     */
    #[\NoDiscard]
    public function count(AdminPendingTask $task): ?int
    {
        try {
            return match ($task) {
                AdminPendingTask::CheatReview => new CheatFindingRepository($this->database)
                    ->countPlayersNeedingReview(),
                AdminPendingTask::IgdbSuggestion => new IgdbSubmissionQueue($this->database)->countOpen(),
                AdminPendingTask::LogEntry => $this->countLogEntries(),
                AdminPendingTask::MergeDifference => new VersionDifferenceFinder($this->database)
                    ->countGamesWithNewTrophies(),
                AdminPendingTask::PlayerReport => new PlayerReportAdminService($this->database)
                    ->countReportedPlayers(),
                AdminPendingTask::PsnpPlusDifference => $this->countPsnpPlusDifferences(),
            };
        } catch (Throwable $exception) {
            error_log(sprintf('Unable to count pending admin task %s: %s', $task->name, $exception->getMessage()));

            return null;
        }
    }

    private function countLogEntries(): int
    {
        $query = $this->database->prepare('SELECT COUNT(*) FROM log');
        $query->execute();

        return (int) $query->fetchColumn();
    }

    private function countPsnpPlusDifferences(): ?int
    {
        if ($this->psnpPlusClient->getTrophiesByPsnprofilesId() === []) {
            // Without a cached list every game with unobtainable trophies would look like a difference.
            return null;
        }

        return new PsnpPlusService($this->database, $this->psnpPlusClient)->buildReport()->countEntries();
    }
}
