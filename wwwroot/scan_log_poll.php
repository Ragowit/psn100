<?php

declare(strict_types=1);

use PSN100\AboutPageScanLogController;
use PSN100\AboutPageService;
use PSN100\IpRateLimitService;
use PSN100\JsonResponseEmitter;

require_once __DIR__ . '/init.php';

$aboutPageService = new AboutPageService($database, $utility);
$jsonResponder = new JsonResponseEmitter();
$rateLimitService = new IpRateLimitService($database);
$controller = AboutPageScanLogController::create($aboutPageService, $jsonResponder, $rateLimitService);

$controller->handle($_GET ?? [], $_SERVER ?? []);
