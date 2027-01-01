<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\CheaterRequestHandler;
use PSN100\Admin\CheaterService;
use PSN100\BootstrapAssets;
use PSN100\Html;

require_once __DIR__ . '/bootstrap.php';

$notice = new CheaterRequestHandler(new CheaterService($database))
    ->handle(AdminRequest::fromGlobals($_SERVER, $_POST));
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Cheater</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <?= $notice?->render(); ?>
            <form method="post" autocomplete="off">
                <?php AdminBootstrap::renderCsrfField(); ?>
                Player:<br>
                <input type="text" name="player" required><br><br>
                <input type="submit" value="Submit">
            </form>
        </div>
    </body>
</html>
