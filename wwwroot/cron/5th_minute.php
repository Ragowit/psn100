<?php

declare(strict_types=1);

use PSN100\Cron\CronJobEntryPoint;
use PSN100\Cron\CronJobInterface;
use PSN100\Cron\PlayerRankingCronJob;
use PSN100\Cron\PlayerRankingUpdater;
use PSN100\Psn100Logger;

require_once __DIR__ . '/bootstrap.php';

$entryPoint = CronJobEntryPoint::create(dirname(__DIR__));
$entryPoint->runWithFactory(static function (\PDO $database): CronJobInterface {
    $playerRankingUpdater = new PlayerRankingUpdater(
        $database,
        logger: new Psn100Logger($database),
    );

    return new PlayerRankingCronJob($playerRankingUpdater);
});
