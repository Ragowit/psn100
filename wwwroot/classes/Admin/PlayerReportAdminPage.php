<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use RuntimeException;

/**
 * Lists the players that visitors have reported, and deletes the reports that the admin has dealt with.
 */
final readonly class PlayerReportAdminPage
{
    public function __construct(private PlayerReportAdminService $reports)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new PlayerReportAdminService($database));
    }

    public function handle(AdminRequest $request): PlayerReportAdminPageResult
    {
        $notice = $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => $this->deleteReport($request))
            : null;

        return new PlayerReportAdminPageResult($this->reports->getReportedPlayers(), $notice);
    }

    private function deleteReport(AdminRequest $request): AdminNotice
    {
        $reportId = $request->getPostPositiveInt('delete_id');

        if ($reportId === null || !$this->reports->deleteReport($reportId)) {
            throw new RuntimeException('There is no such report. It may already be deleted.');
        }

        return AdminNotice::success(sprintf('Report %d is deleted.', $reportId));
    }
}
