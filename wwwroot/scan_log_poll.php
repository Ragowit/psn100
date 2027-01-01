<?php

declare(strict_types=1);

use PSN100\AboutPageScanLogController;
use PSN100\AboutPageService;
use PSN100\IpRateLimitService;
use PSN100\JsonResponseEmitter;

require_once __DIR__ . '/init.php';

$controller = new AboutPageScanLogController(
    new AboutPageService($database),
    new JsonResponseEmitter(),
    new IpRateLimitService($database)
);
$controller->handle($_GET, $_SERVER);
