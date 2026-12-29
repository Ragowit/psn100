<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\PlayerReportAdminPage;
use PSN100\Admin\PlayerReportAdminService;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\HttpMethod;
use PSN100\RouteName;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$playerReportAdminService = new PlayerReportAdminService($database);
$playerReportAdminPage = new PlayerReportAdminPage($playerReportAdminService);
$pageResult = $playerReportAdminPage->handle(
    $_POST ?? [],
    $_SERVER['REQUEST_METHOD'] ?? HttpMethod::Get->value
);

$reportedPlayers = $pageResult->getReportedPlayers();
$successMessage = $pageResult->getSuccessMessage();
$errorMessage = $pageResult->getErrorMessage();
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Reported Players</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-report-delete.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <?php if ($successMessage !== null) { ?>
                <div class="alert alert-success" role="alert">
                    <?= Html::escape($successMessage); ?>
                </div>
            <?php } ?>
            <?php if ($errorMessage !== null) { ?>
                <div class="alert alert-warning" role="alert">
                    <?= Html::escape($errorMessage); ?>
                </div>
            <?php } ?>
            <?php foreach ($reportedPlayers as $reportedPlayer) { ?>
                <div class="mb-3">
                    <a href="<?= Html::escape(RouteName::Player->getPath($reportedPlayer->getOnlineId())); ?>">
                        <?= Html::escape($reportedPlayer->getOnlineId()); ?>
                    </a>
                    <div class="mt-2">
                        <?= $reportedPlayer->getExplanation() |> Html::escape(...) |> nl2br(...); ?>
                    </div>
                    <div class="mt-2">
                        <form method="post" class="d-inline js-report-delete-form">
                            <?php AdminBootstrap::renderCsrfField(); ?>
                            <input type="hidden" name="delete_id" value="<?= (int) $reportedPlayer->getReportId(); ?>">
                            <button type="submit" class="btn btn-link p-0">Delete</button>
                        </form>
                    </div>
                </div>
                <hr>
            <?php } ?>
        </div>
    </body>
</html>
