<?php

declare(strict_types=1);

use PSN100\Image\ThumbnailResponse;
use PSN100\MaintenanceMode;
use PSN100\MaintenanceResponder;

require_once __DIR__ . '/autoload.php';

$defaultMaintenanceState = false;
$maintenanceMode = MaintenanceMode::fromEnvironment(
    $_SERVER ?? [],
    __DIR__ . '/maintenance.php',
    $defaultMaintenanceState
);

if ($maintenanceMode->isEnabled()) {
    $maintenanceResponder = new MaintenanceResponder();
    $maintenanceResponder->respond($maintenanceMode);
}

// A page can have a hundred thumbnails, so they have to do without a connection to the database.
$thumbnailResponse = ThumbnailResponse::to((string) ($_SERVER['REQUEST_URI'] ?? ''));

if ($thumbnailResponse !== null) {
    $thumbnailResponse->send();
    exit;
}

require_once __DIR__ . '/init.php';

$applicationRunner = $applicationBootstrapper->createApplicationRunner($maintenanceMode);
$applicationRunner->run();
