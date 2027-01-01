<?php

declare(strict_types=1);

use PSN100\Cron\CronJobInterface;
use PSN100\Cron\CronJobRunner;
use PSN100\Cron\PlayerRankingCronJob;

require_once __DIR__ . '/bootstrap.php';

new CronJobRunner()->runAlone(
    __FILE__,
    static fn (PDO $database): CronJobInterface => new PlayerRankingCronJob($database)
);
