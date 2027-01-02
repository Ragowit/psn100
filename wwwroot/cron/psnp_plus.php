<?php

declare(strict_types=1);

use PSN100\Cron\CronJobInterface;
use PSN100\Cron\CronJobRunner;
use PSN100\Cron\PsnpPlusCronJob;
use PSN100\PsnpPlus\PsnpPlusClient;

require_once __DIR__ . '/bootstrap.php';

new CronJobRunner()->runAlone(
    __FILE__,
    static fn (PDO $database): CronJobInterface => new PsnpPlusCronJob($database, new PsnpPlusClient())
);
