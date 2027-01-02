<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\RequestParameter;
use PSN100\StaticAsset;
use PSN100\TrophyMetaStatus;

require_once __DIR__ . '/bootstrap.php';

$trophyIds = str_replace(',', "\n", RequestParameter::toText($_GET['trophy'] ?? null));
$selectedStatus = TrophyMetaStatus::tryFrom((int) RequestParameter::toText($_GET['status'] ?? '1'));
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Unobtainable Trophy</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-task-form.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a>

            <h1 class="h4 mt-3">Unobtainable trophies</h1>
            <p class="text-body-secondary">
                An unobtainable trophy doesn't count, neither in its game nor for the players who have earned it. Fill
                in a game for all of its trophies, or the trophies one by one. A merged game follows when all of its
                versions have the same status.
            </p>
            <form class="row g-3" method="post" action="unobtainable_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="game">Game ID</label>
                    <input type="number" class="form-control" id="game" name="game" min="1">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="trophy">Trophy ID</label>
                    <textarea class="form-control" id="trophy" name="trophy"
                        rows="10"><?= Html::escape($trophyIds); ?></textarea>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <?php foreach ([TrophyMetaStatus::Unobtainable, TrophyMetaStatus::Obtainable] as $status) { ?>
                            <option value="<?= $status->value; ?>"<?=
                                $status === $selectedStatus ? ' selected' : '';
                            ?>><?= Html::escape(ucfirst($status->label())); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>

            <div id="task-status" class="mt-4"></div>
        </div>
    </body>
</html>
