<?php

declare(strict_types=1);

use PSN100\Cron\CronJobInterface;
use PSN100\Cron\CronJobRunner;
use PSN100\Cron\ThirtyMinuteCronJob;

require_once __DIR__ . '/bootstrap.php';

if (sscanf($_SERVER['argv'][1] ?? '', 'worker=%d', $workerId) !== 1 || $workerId < 1) {
    fwrite(STDERR, "Tell which worker it is: php 30th_minute.php worker=1\n");
    exit(1);
}

new CronJobRunner()->run(
    static fn (PDO $database): CronJobInterface => new ThirtyMinuteCronJob($database, $workerId)
);
