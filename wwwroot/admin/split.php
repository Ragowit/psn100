<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\Merge\SplitOutcome;
use PSN100\RequestParameter;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$versionId = RequestParameter::toPositiveInt($_GET['version'] ?? null);
$selectedOutcome = SplitOutcome::tryFrom(RequestParameter::toText($_GET['obsolete'] ?? null));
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
        <title>Admin ~ Split Merged Games</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-task-form.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a>

            <h1 class="h4 mt-3">Split merged games</h1>
            <p class="text-body-secondary">
                A version that isn't merged anymore is a game of its own. It keeps what has been decided about the
                merged game: the status, the unobtainable trophies, the message and the IGDB game.
            </p>

            <h2 class="h4 mt-5">Take one version out</h2>
            <p class="text-body-secondary">
                For a version that doesn't have the same trophies as the others. The list with fewer trophies should be
                obsolete afterwards, and gets the other one as its replacement. Trophies that only this version has are
                deleted from the merged game. So is the whole merged game, if only one version would be left in it.
            </p>
            <form class="row g-3" method="post" action="split_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <input type="hidden" name="task" value="split">
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="split-version">Version ID</label>
                    <input type="number" class="form-control" id="split-version" name="version" min="1" required
                        value="<?= $versionId; ?>">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="split-obsolete">Obsolete afterwards</label>
                    <select class="form-select" id="split-obsolete" name="obsolete" required>
                        <option value="">Choose…</option>
                        <?php
                        foreach (SplitOutcome::cases() as $outcome) {
                            ?>
                            <option value="<?= Html::escape($outcome->value); ?>"<?=
                                $outcome === $selectedOutcome ? ' selected' : '';
                            ?>>
                                <?= Html::escape($outcome->label()); ?>
                            </option>
                            <?php
                        }
                        ?>
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl-3 align-self-end">
                    <button type="submit" class="btn btn-primary">Take out</button>
                </div>
            </form>

            <h2 class="h4 mt-5">Reset a merged game</h2>
            <p class="text-body-secondary">
                Takes all versions out. They can be merged into the same game again.
            </p>
            <form class="row g-3" method="post" action="split_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <input type="hidden" name="task" value="reset">
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="reset-game">Game ID</label>
                    <input type="number" class="form-control" id="reset-game" name="game" min="1" required>
                </div>
                <div class="col-12 col-md-6 col-xl-3 align-self-end">
                    <button type="submit" class="btn btn-primary">Reset</button>
                </div>
            </form>

            <h2 class="h4 mt-5" id="delete">Delete a merged game</h2>
            <p class="text-body-secondary">Takes all versions out, and deletes the merged game.</p>
            <form class="row g-3" method="post" action="split_process.php" autocomplete="off" data-task-form>
                <?php AdminBootstrap::renderCsrfField(); ?>
                <input type="hidden" name="task" value="delete">
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="delete-game">Game ID</label>
                    <input type="number" class="form-control" id="delete-game" name="game" min="1" required
                        value="<?= $gameId; ?>">
                </div>
                <div class="col-12 col-md-6 col-xl-3 align-self-end">
                    <button type="submit" class="btn btn-danger">Delete</button>
                </div>
            </form>

            <div id="task-status" class="mt-4"></div>
        </div>
    </body>
</html>
