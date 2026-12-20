<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbFilterOptionsController;
use PSN100\IpRateLimitService;
use PSN100\JsonResponseEmitter;

require_once __DIR__ . '/init.php';

$controller = new IgdbFilterOptionsController(
    new IgdbFilterOptionRepository($database),
    new JsonResponseEmitter(),
    new IpRateLimitService($database)
);
$controller->handle($_GET ?? [], $_SERVER ?? []);
