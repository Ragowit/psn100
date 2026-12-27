<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminNavigation;
use PSN100\Admin\AdminPendingTaskService;
use PSN100\BootstrapAssets;
use PSN100\Html;

require_once __DIR__ . '/bootstrap.php';

$navigation = new AdminNavigation();
$navigationItems = $navigation->getItems();
$pendingTaskService = new AdminPendingTaskService($database);
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin</title>
    </head>
    <body>
        <div class="p-4">
            <p>
                <form method="post" action="/admin/logout.php" class="d-inline">
                    <?php AdminBootstrap::renderCsrfField(); ?>
                    <button type="submit" class="btn btn-link p-0 align-baseline">Log out</button>
                </form>
                <?php
                $authenticatedUsername = AdminBootstrap::createAuthService()->getAuthenticatedUsername();
                if ($authenticatedUsername !== null) {
                    echo ' (' . Html::escape($authenticatedUsername) . ')';
                }
                ?>
            </p>
            <ul>
                <?php foreach ($navigationItems as $item) { ?>
                    <?php
                    $pendingTask = $item->getPendingTask();
                    $pendingCount = $pendingTask === null ? 0 : $pendingTaskService->count($pendingTask);
                    ?>
                    <li>
                        <a href="<?= Html::escape($item->getHref()); ?>"<?=
                            $pendingCount === 0 ? '' : ' class="fw-bold"';
                        ?>>
                            <?= Html::escape($item->getLabel()); ?>
                            <?php if ($pendingCount === null) { ?>
                                <span title="The number could not be read">(?)</span>
                            <?php } elseif ($pendingCount > 0) { ?>
                                (<?= number_format($pendingCount); ?>)
                            <?php } ?>
                        </a>
                    </li>
                <?php } ?>
            </ul>
        </div>
    </body>
</html>
