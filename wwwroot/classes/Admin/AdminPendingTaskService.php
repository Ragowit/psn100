<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\CheatDetection\CheatFindingRepository;
use PSN100\Igdb\IgdbSubmissionQueue;
use PSN100\Merge\VersionDifferenceFinder;
use PSN100\PsnpPlus\PsnpPlusList;
use Throwable;

/**
 * Counts what waits for the admin, for the menu on the admin start page.
 */
final readonly class AdminPendingTaskService
{
    public function __construct(private PDO $database)
    {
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
                AdminPendingTask::PsnpPlusDifference => new PsnpPlusList($this->database)->compare()?->countGames(),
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
}
