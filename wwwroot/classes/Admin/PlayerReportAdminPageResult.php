<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class PlayerReportAdminPageResult
{
    /**
     * @param list<ReportedPlayer> $reportedPlayers
     */
    public function __construct(public array $reportedPlayers, public ?AdminNotice $notice)
    {
    }
}
