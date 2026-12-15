<?php

declare(strict_types=1);

use PSN100\Cron\CheatDetectionBackfillJob;
use PSN100\Cron\CronJobEntryPoint;

// One-time setup for automatic cheat detection. Run once after
// database/cheat_detection_findings.sql: php wwwroot/cron/cheat_detection_backfill.php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../classes/Psn100Logger.php';

$entryPoint = CronJobEntryPoint::create(dirname(__DIR__));
$entryPoint->runJob(CheatDetectionBackfillJob::class);
