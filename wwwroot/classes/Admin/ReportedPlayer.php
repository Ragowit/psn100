<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class ReportedPlayer
{
    public function __construct(
        public int $reportId,
        public string $onlineId,
        public string $explanation,
    ) {
    }
}
