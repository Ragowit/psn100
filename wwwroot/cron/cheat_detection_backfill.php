<?php

declare(strict_types=1);

use PSN100\Cron\CheatDetectionBackfillJob;
use PSN100\Cron\CronJobInterface;
use PSN100\Cron\CronJobRunner;

// One-time setup for automatic cheat detection. Run once after
// database/cheat_detection_findings.sql: php wwwroot/cron/cheat_detection_backfill.php

require_once __DIR__ . '/bootstrap.php';

new CronJobRunner()->runAlone(
    __FILE__,
    static fn (PDO $database): CronJobInterface => new CheatDetectionBackfillJob($database)
);
