<?php

declare(strict_types=1);

use PSN100\Cron\CronJobInterface;
use PSN100\Cron\CronJobRunner;
use PSN100\Cron\DailyCronJob;

require_once __DIR__ . '/bootstrap.php';

new CronJobRunner()->runAlone(
    __FILE__,
    static fn (PDO $database): CronJobInterface => new DailyCronJob($database)
);

// PSNP+ may not answer for days. This script has a lock of its own, so that the job above still runs every night.
require __DIR__ . '/psnp_plus.php';
