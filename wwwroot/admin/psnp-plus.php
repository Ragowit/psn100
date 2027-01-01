<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\PsnpPlusPage;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\StaticAsset;
use PSN100\TrophyMetaStatus;

require_once __DIR__ . '/bootstrap.php';

$result = PsnpPlusPage::fromDatabase($database)->handle(AdminRequest::fromGlobals($_SERVER, $_POST));
$report = $result->report;

$linkPsnprofilesId = static fn (int $psnprofilesId): string => sprintf(
    '<a href="https://psnprofiles.com/trophies/%1$d" target="_blank" rel="noopener">%1$d</a>',
    $psnprofilesId
);
$linkTrophies = static fn (TrophyMetaStatus $status, array $trophyIds): string => $trophyIds === [] ? '' : sprintf(
    '<a href="unobtainable.php?status=%d&amp;trophy=%s">%s</a>: %s<br>',
    $status->value,
    implode(',', $trophyIds),
    Html::escape($status->name),
    implode(', ', array_keys($trophyIds))
);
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
        <script src="<?= Html::escape(StaticAsset::url('/js/localized-date-formatter.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <?= $result->notice?->render(); ?>

            <h1>PSNP+ changes</h1>

            <form method="post" class="mb-3">
                <?php AdminBootstrap::renderCsrfField(); ?>
                <p>
                    <button type="submit" name="refresh" value="1" class="btn btn-primary">Refresh PSNP+ list</button>
                    <?php if ($report === null) { ?>
                        It hasn't been downloaded yet.
                    <?php } else { ?>
                        Downloaded
                        <time class="js-localized-datetime"
                            datetime="<?= Html::escape($report->downloadedAt->format(DATE_ATOM)); ?>"><?=
                                Html::escape($report->downloadedAt->format('Y-m-d H:i'));
                            ?> UTC</time>.
                    <?php } ?>
                </p>

                <?php foreach ($report->missingGames ?? [] as $psnprofilesId) { ?>
                    <p>
                        PSNProfiles ID <?= $linkPsnprofilesId($psnprofilesId); ?> not in our database.
                        <button type="submit" name="hide" value="<?= $psnprofilesId; ?>"
                            class="btn btn-sm btn-outline-secondary">Hide</button>
                    </p>
                <?php } ?>

                <?php if (($report->hiddenGames ?? []) !== []) { ?>
                    <details>
                        <summary>Hidden games that we don't have (<?= count($report->hiddenGames); ?>)</summary>
                        <?php foreach ($report->hiddenGames as $psnprofilesId) { ?>
                            <p>
                                PSNProfiles ID <?= $linkPsnprofilesId($psnprofilesId); ?>
                                <button type="submit" name="show" value="<?= $psnprofilesId; ?>"
                                    class="btn btn-sm btn-outline-secondary">Show</button>
                            </p>
                        <?php } ?>
                    </details>
                <?php } ?>
            </form>

            <?php foreach ($report->differences ?? [] as $game) { ?>
                <div class="mb-3">
                    <strong>
                        <a href="../game/<?= $game->gameId; ?>" target="_blank" rel="noopener"><?=
                            Html::escape($game->gameName);
                        ?></a>
                    </strong><br>
                    <?= $linkTrophies(TrophyMetaStatus::Unobtainable, $game->unobtainable); ?>
                    <?= $linkTrophies(TrophyMetaStatus::Obtainable, $game->obtainable); ?>
                    <?php if ($game->unknown !== []) { ?>
                        Not in our database: <?= implode(', ', $game->unknown); ?>.
                        <a href="rescan.php?game=<?= $game->gameId; ?>">Rescan the game</a> or
                        <a href="detail.php?game=<?= $game->gameId; ?>">check its PSNProfiles ID</a>.
                    <?php } ?>
                </div>
            <?php } ?>

            <h1>No longer in PSNP+ (all trophies fixed!)</h1>

            <?php foreach ($report->unlistedGames ?? [] as $game) { ?>
                <div class="mb-3">
                    <strong>
                        <a href="../game/<?= $game->gameId; ?>" target="_blank" rel="noopener"><?=
                            Html::escape($game->gameName);
                        ?></a>
                    </strong><br>
                    <?= $linkTrophies(TrophyMetaStatus::Obtainable, $game->obtainable); ?>
                    <?php if ($game->psnprofilesId === null) { ?>
                        It <a href="detail.php?game=<?= $game->gameId; ?>">has no PSNProfiles ID</a> here, so it may
                        still be on the list.
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </body>
</html>
