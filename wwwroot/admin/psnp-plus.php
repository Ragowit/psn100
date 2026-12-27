<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\PsnpPlusService;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\TrophyMetaStatus;

require_once __DIR__ . '/bootstrap.php';

$psnpPlusService = new PsnpPlusService($database);
$psnpPlusReport = null;
$errorMessages = [];
$successMessages = [];

$flashSuccess = $_GET['success'] ?? null;
if (is_string($flashSuccess)) {
    $trimmed = trim($flashSuccess);
    if ($trimmed !== '') {
        $successMessages[] = $trimmed;
    }
}

$flashError = $_GET['error'] ?? null;
if (is_string($flashError)) {
    $trimmed = trim($flashError);
    if ($trimmed !== '') {
        $errorMessages[] = $trimmed;
    }
}

try {
    $psnpPlusReport = $psnpPlusService->buildReport();
} catch (RuntimeException $exception) {
    $errorMessages[] = $exception->getMessage();
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ PSNP+</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>

            <h1>PSNP+ changes</h1>

            <form method="post" action="/admin/psnp-plus-refresh.php" class="mb-3">
                    <?php AdminBootstrap::renderCsrfField(); ?>
                <button type="submit" class="btn btn-primary">Refresh PSNP+ cache</button>
            </form>

            <?php foreach ($successMessages as $successMessage) { ?>
                <div class="alert alert-success" role="alert">
                    <?= Html::escape($successMessage); ?>
                </div>
            <?php } ?>

            <?php foreach ($errorMessages as $errorMessage) { ?>
                <div class="alert alert-danger" role="alert">
                    <?= Html::escape($errorMessage); ?>
                </div>
            <?php } ?>

            <?php if ($psnpPlusReport !== null && $errorMessages === []) { ?>
                <?php if ($psnpPlusReport->hasMissingGames()) { ?>
                    <div class="mb-3">
                        <?php foreach ($psnpPlusReport->getMissingGames() as $missingGame) { ?>
                            <p>
                                PSNProfiles ID <a href="<?= Html::escape($missingGame->getPsnprofilesUrl()); ?>"
                                    target="_blank"
                                    rel="noopener"><?= Html::escape((string) $missingGame->getPsnprofilesId()); ?></a>
                                    not in our database.
                            </p>
                        <?php } ?>
                    </div>
                <?php } ?>

                <?php foreach ($psnpPlusReport->getGameDifferences() as $difference) { ?>
                    <div class="mb-3">
                        <strong>
                            <a href="../game/<?= $difference->getGameId(); ?>" target="_blank" rel="noopener">
                                <?= Html::escape($difference->getGameName()); ?>
                            </a>
                        </strong><br>

                        <?php if ($difference->hasUnobtainable()) { ?>
                            <a href="unobtainable.php?status=<?= TrophyMetaStatus::Unobtainable->value ?>&amp;trophy=<?=
                                $difference->getUnobtainableTrophyIdQuery();
                            ?>">Unobtainable</a>:
                                <?= Html::escape($difference->getUnobtainableOrderList()); ?><br>
                        <?php } ?>

                        <?php if ($difference->hasObtainable()) { ?>
                            <a href="unobtainable.php?status=<?= TrophyMetaStatus::Obtainable->value ?>&amp;trophy=<?=
                                $difference->getObtainableTrophyIdQuery();
                            ?>">Obtainable</a>:
                                <?= Html::escape($difference->getObtainableOrderList()); ?><br>
                        <?php } ?>
                    </div>
                <?php } ?>

                <h1>No longer in PSNP+ (all trophies fixed!)</h1>

                <?php foreach ($psnpPlusReport->getFixedGames() as $fixedGame) { ?>
                    <div class="mb-3">
                        <strong>
                            <a href="../game/<?= $fixedGame->getGameId(); ?>" target="_blank" rel="noopener">
                                <?= Html::escape($fixedGame->getGameName()); ?>
                            </a>
                        </strong><br>

                        <?php if ($fixedGame->hasTrophies()) { ?>
                            <a href="unobtainable.php?status=<?= TrophyMetaStatus::Obtainable->value ?>&amp;trophy=<?=
                                $fixedGame->getTrophyIdQuery();
                            ?>">Obtainable</a>:
                                <?= Html::escape($fixedGame->getTrophyIdList()); ?><br>
                        <?php } ?>
                    </div>
                <?php } ?>
            <?php } ?>
        </div>
    </body>
</html>
