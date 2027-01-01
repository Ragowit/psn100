<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Saves what visitors report about players, until an admin has handled it.
 */
final readonly class PlayerReportService
{
    public const int MAX_EXPLANATION_LENGTH = 256;

    private const int MAX_WAITING_REPORTS = 10;

    public function __construct(private PDO $database)
    {
    }

    public function submitReport(int $accountId, string $ipAddress, string $explanation): PlayerReportResult
    {
        // Two reports from the same address could otherwise both get past the checks.
        return DatabaseLock::run(
            $this->database,
            'psn100_report_' . md5($ipAddress),
            function () use ($accountId, $ipAddress, $explanation): PlayerReportResult {
                $reportedAccountIds = $this->fetchReportedAccountIds($ipAddress);

                if (in_array($accountId, $reportedAccountIds, true)) {
                    return PlayerReportResult::error("You've already reported this player.");
                }

                if (count($reportedAccountIds) >= self::MAX_WAITING_REPORTS) {
                    return PlayerReportResult::error(sprintf(
                        'You already have %d reports waiting to be processed. Please try again later.',
                        self::MAX_WAITING_REPORTS
                    ));
                }

                $this->insert($accountId, $ipAddress, $explanation);

                return PlayerReportResult::success('Player reported successfully.');
            }
        );
    }

    /**
     * @return array<int>
     */
    private function fetchReportedAccountIds(string $ipAddress): array
    {
        $query = $this->database->prepare('SELECT account_id FROM player_report WHERE ip_address = :ip_address');
        $query->bindValue(':ip_address', $ipAddress, PDO::PARAM_STR);
        $query->execute();

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN));
    }

    private function insert(int $accountId, string $ipAddress, string $explanation): void
    {
        $query = $this->database->prepare(
            'INSERT INTO player_report (account_id, ip_address, explanation)
            VALUES (:account_id, :ip_address, :explanation)'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $query->bindValue(':ip_address', $ipAddress, PDO::PARAM_STR);
        $query->bindValue(':explanation', $explanation, PDO::PARAM_STR);
        $query->execute();
    }
}
