<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;

final readonly class PlayerReportAdminService
{
    public function __construct(
        private PDO $database,
    ) {
    }

    /**
     * @return bool whether there was such a report
     */
    public function deleteReport(int $reportId): bool
    {
        $query = $this->database->prepare('DELETE FROM player_report WHERE report_id = :report_id');
        $query->bindValue(':report_id', $reportId, PDO::PARAM_INT);
        $query->execute();

        return $query->rowCount() > 0;
    }

    #[\NoDiscard]
    public function countReportedPlayers(): int
    {
        $query = $this->database->prepare('SELECT COUNT(*) FROM player_report pr JOIN player p USING (account_id)');
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * @return list<ReportedPlayer>
     */
    public function getReportedPlayers(): array
    {
        $query = $this->database->prepare(
            'SELECT pr.report_id, p.online_id, pr.explanation
            FROM player_report pr
            JOIN player p USING (account_id)
            ORDER BY pr.report_id'
        );
        $query->execute();

        return array_values(array_map(
            static fn (array $report): ReportedPlayer => new ReportedPlayer(
                (int) $report['report_id'],
                (string) $report['online_id'],
                (string) $report['explanation']
            ),
            $query->fetchAll(PDO::FETCH_ASSOC)
        ));
    }
}
