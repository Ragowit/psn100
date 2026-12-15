<?php

declare(strict_types=1);

use PSN100\Cron\CronJobEntryPoint;
use PSN100\Cron\WeeklyCronJob;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../classes/PlayerStatus.php';

$entryPoint = CronJobEntryPoint::create(dirname(__DIR__));
$entryPoint->runJob(WeeklyCronJob::class);
