<?php

declare(strict_types=1);

use PSN100\Cron\CronJobEntryPoint;
use PSN100\Cron\HourlyCronJob;

require_once __DIR__ . '/bootstrap.php';

$entryPoint = CronJobEntryPoint::create(dirname(__DIR__));
$entryPoint->runJob(HourlyCronJob::class);
