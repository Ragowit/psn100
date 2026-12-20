<?php

declare(strict_types=1);

use PSN100\Cron\CronJobEntryPoint;
use PSN100\Cron\CronJobInterface;
use PSN100\Cron\IgdbSyncCronJob;
use PSN100\Igdb\CurlIgdbHttpTransport;
use PSN100\Igdb\IgdbAutoMatcher;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbGameFetcher;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbMatchRepository;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\Igdb\IgdbSubmissionResolver;
use PSN100\Igdb\IgdbSyncService;
use PSN100\Psn100Logger;

require_once __DIR__ . '/bootstrap.php';

$entryPoint = CronJobEntryPoint::create(dirname(__DIR__));
$entryPoint->runWithFactory(static function (\PDO $database): CronJobInterface {
    $config = IgdbConfig::fromEnvironment();
    if (!$config->isComplete()) {
        throw new RuntimeException('IGDB_CLIENT_ID and IGDB_CLIENT_SECRET must be set to run the IGDB sync.');
    }

    $state = new IgdbStateRepository($database);
    $logger = new Psn100Logger($database);
    $client = new IgdbClient($config, new CurlIgdbHttpTransport(), $state);
    $links = new IgdbLinkRepository($database);
    $syncService = new IgdbSyncService(
        new IgdbGameFetcher($client),
        new IgdbGameRepository($database),
        $links,
        $logger,
    );

    return new IgdbSyncCronJob(
        $syncService,
        $state,
        $logger,
        submissionResolver: new IgdbSubmissionResolver($client, new IgdbSubmissionRepository($database)),
        autoMatcher: new IgdbAutoMatcher(
            $client,
            new IgdbMatchRepository($database),
            $links,
            new IgdbRejectionRepository($database),
            $logger,
        ),
        filterOptions: new IgdbFilterOptionRepository($database, $state),
    );
});
