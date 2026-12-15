<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../classes/CsrfTokenManager.php';
require_once __DIR__ . '/../classes/SessionManager.php';
require_once __DIR__ . '/../classes/HttpMethod.php';
require_once __DIR__ . '/../classes/BootstrapAssets.php';
require_once __DIR__ . '/../classes/Html.php';

AdminBootstrap::requireAuthenticatedAdminPage();
