<?php

declare(strict_types=1);

use PSN100\Cron\ThirtyMinuteCronJobApplication;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../classes/TrophyCalculator.php';
require_once __DIR__ . '/../classes/Psn100Logger.php';

$application = ThirtyMinuteCronJobApplication::fromGlobals(
    dirname(__DIR__),
    $_SERVER['argv'] ?? []
);

$application->run();
