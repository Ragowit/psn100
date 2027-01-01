<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\GameResetRequestHandler;
use PSN100\BootstrapAssets;
use PSN100\GameResetAction;
use PSN100\GameResetService;
use PSN100\Html;
use PSN100\RequestParameter;

require_once __DIR__ . '/bootstrap.php';

$gameResetService = new GameResetService($database);
$requestHandler = new GameResetRequestHandler($gameResetService);

$request = AdminRequest::fromGlobals($_SERVER ?? [], $_POST ?? []);
$result = $requestHandler->handleRequest($request);
$success = $result->getSuccessMessage();
$error = $result->getErrorMessage();
$gameId = RequestParameter::toPositiveInt($_GET['game'] ?? null);

?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Reset / Delete</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <form method="post" action="/admin/reset.php" autocomplete="off">
                    <?php AdminBootstrap::renderCsrfField(); ?>
                Game ID:<br>
                <input type="number" name="game" value="<?= $gameId; ?>"><br>
                Reset or Delete:<br>
                <select name="status">
                    <option value="<?= Html::escape((string) GameResetAction::RESET->value); ?>">Reset</option>
                    <option value="<?= Html::escape((string) GameResetAction::DELETE->value); ?>">Delete</option>
                </select><br><br>
                <input type="submit" value="Submit">
            </form>

            <?php
            if ($error !== null) {
                echo $error;
            }

            if ($success !== null) {
                echo $success;
            }
            ?>
        </div>
    </body>
</html>
