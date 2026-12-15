<?php

declare(strict_types=1);

// One-time setup for automatic cheat detection. Run once after
// database/cheat_detection_findings.sql: php wwwroot/cron/cheat_detection_backfill.php

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/classes/Cron/CronJobEntryPoint.php';
require_once dirname(__DIR__) . '/classes/Cron/CheatDetectionBackfillJob.php';

$entryPoint = CronJobEntryPoint::create(dirname(__DIR__));
$entryPoint->runJob(CheatDetectionBackfillJob::class);
