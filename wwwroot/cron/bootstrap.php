<?php

declare(strict_types=1);

use PSN100\Cron\CronCliAccessGuard;

require_once dirname(__DIR__) . '/autoload.php';

CronCliAccessGuard::requireCliExecution();
