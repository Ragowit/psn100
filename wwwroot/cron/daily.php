<?php

declare(strict_types=1);

use PSN100\Cron\CronJobEntryPoint;
use PSN100\Cron\DailyCronJob;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../classes/TrophyMetaStatus.php';
require_once __DIR__ . '/../classes/GameAvailabilityStatus.php';
require_once __DIR__ . '/../classes/TrophyRarityName.php';

$entryPoint = CronJobEntryPoint::create(dirname(__DIR__));
$entryPoint->runJob(DailyCronJob::class);
