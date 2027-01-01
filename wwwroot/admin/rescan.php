<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\RequestParameter;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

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
        <title>Admin ~ Rescan Game</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-task-form.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a>

            <h1 class="h4 mt-3">Rescan a game</h1>
            <p class="text-body-secondary">Fetches everything about the game from Sony again.</p>
            <form class="row g-3" method="post" action="rescan_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="game">Game ID</label>
                    <input type="number" class="form-control" id="game" name="game" min="1" required
                        value="<?= $gameId; ?>">
                </div>
                <div class="col-12 col-md-6 col-xl-3 align-self-end">
                    <button type="submit" class="btn btn-primary">Rescan</button>
                </div>
            </form>

            <div id="task-status" class="mt-4"></div>
        </div>
    </body>
</html>
