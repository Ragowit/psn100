<?php

declare(strict_types=1);

// One-off migration of existing PSN artwork to the image registry.
// See wwwroot/classes/Image/Migration/ImageMigrationCommand.php for the phases.

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/classes/Cron/CronJobBootstrapper.php';
require_once dirname(__DIR__) . '/classes/Image/Migration/ImageMigrationCommand.php';

$bootstrapper = CronJobBootstrapper::create(dirname(__DIR__));
$bootstrapper->bootstrap();

$database = $bootstrapper->getDatabase();
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

exit((new ImageMigrationCommand($database))->run(array_slice($argv, 1)));
