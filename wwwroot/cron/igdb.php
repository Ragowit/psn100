<?php

declare(strict_types=1);

use PSN100\Cron\CronJobInterface;
use PSN100\Cron\CronJobRunner;
use PSN100\Cron\IgdbSyncCronJob;
use PSN100\Igdb\CurlIgdbHttpTransport;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbStateRepository;

require_once __DIR__ . '/bootstrap.php';

$config = IgdbConfig::fromEnvironment();
if (!$config->isComplete()) {
    throw new RuntimeException('IGDB_CLIENT_ID and IGDB_CLIENT_SECRET must be set to run the IGDB sync.');
}

new CronJobRunner()->runAlone(
    __FILE__,
    static fn (PDO $database): CronJobInterface => new IgdbSyncCronJob(
        $database,
        new IgdbClient($config, new CurlIgdbHttpTransport(), new IgdbStateRepository($database))
    )
);
