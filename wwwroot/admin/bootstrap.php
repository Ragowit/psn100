<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;

require_once __DIR__ . '/../init.php';

AdminBootstrap::requireAuthenticatedAdminPage();
