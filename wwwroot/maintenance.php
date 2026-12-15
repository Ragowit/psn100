<?php

declare(strict_types=1);

use PSN100\MaintenancePage;
use PSN100\MaintenancePageRenderer;

require_once __DIR__ . '/autoload.php';

$page = MaintenancePage::createDefault();
$renderer = new MaintenancePageRenderer();

echo $renderer->render($page);
