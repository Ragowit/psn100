<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\RequestParameter;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$childId = RequestParameter::toPositiveInt($_GET['child'] ?? null);
$parentId = RequestParameter::toPositiveInt($_GET['parent'] ?? null);
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Copy</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-task-form.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a>

            <h1 class="h4 mt-3">Copy a game</h1>
            <p class="text-body-secondary">
                Gives the parent, a merged game, everything that the child has: texts, pictures, new trophies, and which
                trophies are unobtainable. The child is merged into the parent as well, if it isn't already.
            </p>
            <form class="row g-3" method="post" action="copy_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="copy-child">Game Child ID</label>
                    <input type="number" class="form-control" id="copy-child" name="child" min="1" required
                        value="<?= $childId; ?>">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="copy-parent">Game Parent ID</label>
                    <input type="number" class="form-control" id="copy-parent" name="parent" min="1" required
                        value="<?= $parentId; ?>">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="copy_icon_url" id="copy-icon-url"
                            value="1" checked>
                        <label class="form-check-label" for="copy-icon-url">Copy icon URL</label>
                    </div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="copy_set_version" id="copy-set-version"
                            value="1" checked>
                        <label class="form-check-label" for="copy-set-version">Copy set version</label>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Copy</button>
                </div>
            </form>

            <div id="task-status" class="mt-4"></div>
        </div>
    </body>
</html>
