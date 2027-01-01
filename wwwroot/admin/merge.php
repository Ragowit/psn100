<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\Merge\MergeMethod;
use PSN100\RequestParameter;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$parentId = RequestParameter::toPositiveInt($_GET['parent'] ?? null);
$childId = RequestParameter::toPositiveInt($_GET['child'] ?? null);
$selectedMethod = MergeMethod::tryFrom(RequestParameter::toText($_GET['method'] ?? null));
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Merge Games</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-task-form.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a>

            <h1 class="h4 mt-3">Clone a game</h1>
            <p class="text-body-secondary">
                Makes a new merged game out of a version, and merges the version into it. The other versions can be
                merged into the new game afterwards.
            </p>
            <form class="row g-3" method="post" action="merge_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <input type="hidden" name="task" value="clone">
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="merge-clone">Clone Game ID</label>
                    <input type="number" class="form-control" id="merge-clone" name="clone" min="1" required>
                </div>
                <div class="col-12 col-md-6 col-xl-3 align-self-end">
                    <button type="submit" class="btn btn-primary">Clone</button>
                </div>
            </form>

            <h2 class="h4 mt-5" id="merge">Merge a game</h2>
            <p class="text-body-secondary">
                Can be done again when the child has more trophies, or with another method when trophies were merged
                with the wrong ones.
            </p>
            <form class="row g-3" method="post" action="merge_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <input type="hidden" name="task" value="merge">
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="merge-parent">Game Parent ID</label>
                    <input type="number" class="form-control" id="merge-parent" name="parent" min="1" required
                        value="<?= $parentId; ?>">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="merge-child">Game Child ID</label>
                    <input type="number" class="form-control" id="merge-child" name="child" min="1" required
                        value="<?= $childId; ?>">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="merge-method">Method</label>
                    <select class="form-select" id="merge-method" name="method">
                        <?php
                        foreach (MergeMethod::cases() as $method) {
                            ?>
                            <option value="<?= Html::escape($method->value); ?>"<?=
                                $method === $selectedMethod ? ' selected' : '';
                            ?>>
                                <?= Html::escape($method->name); ?>
                            </option>
                            <?php
                        }
                        ?>
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl-3 align-self-end">
                    <button type="submit" class="btn btn-primary">Merge</button>
                </div>
            </form>

            <h2 class="h4 mt-5">Merge single trophies</h2>
            <p class="text-body-secondary">
                For the trophies that no method finds, or that all of them merge with the wrong one. Write more than one
                child with commas between.
            </p>
            <form class="row g-3" method="post" action="merge_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <input type="hidden" name="task" value="connect">
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="merge-trophy-parent">Trophy Parent ID</label>
                    <input type="number" class="form-control" id="merge-trophy-parent" name="trophyparent" min="1"
                        required>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="merge-trophy-child">Trophy Child ID</label>
                    <input type="text" class="form-control" id="merge-trophy-child" name="trophychild" required>
                </div>
                <div class="col-12 col-md-6 col-xl-3 align-self-end">
                    <button type="submit" class="btn btn-primary">Merge trophies</button>
                </div>
            </form>

            <div id="task-status" class="mt-4"></div>
        </div>
    </body>
</html>
