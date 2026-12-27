<?php

declare(strict_types=1);

use PSN100\Admin\PsnPlayerLookupRequestHandler;
use PSN100\Admin\PsnPlayerLookupService;
use PSN100\BootstrapAssets;
use PSN100\Html;

require_once __DIR__ . '/bootstrap.php';
require_once '../vendor/autoload.php';

$onlineId = (string) ($_GET['onlineId'] ?? '');
$lookupService = PsnPlayerLookupService::fromDatabase($database);
$handledRequest = PsnPlayerLookupRequestHandler::handle($lookupService, $onlineId);

$normalizedOnlineId = $handledRequest->getNormalizedOnlineId();
$result = $handledRequest->getResult();
$errorMessage = $handledRequest->getErrorMessage();
$decodedNpId = $handledRequest->getDecodedNpId();
$npCountry = $handledRequest->getNpCountry();
$trophySummary = is_array($result) && isset($result['trophySummary']) && is_array($result['trophySummary'])
    ? $result['trophySummary']
    : null;
$earnedTrophies = is_array($trophySummary) && isset(
    $trophySummary['earnedTrophies']
) && is_array($trophySummary['earnedTrophies'])
    ? $trophySummary['earnedTrophies']
    : null;
$totalTrophies = null;

if (is_array($earnedTrophies)) {
    $bronze = isset(
        $earnedTrophies['bronze']
    ) && is_numeric($earnedTrophies['bronze']) ? (int) $earnedTrophies['bronze'] : 0;
    $silver = isset(
        $earnedTrophies['silver']
    ) && is_numeric($earnedTrophies['silver']) ? (int) $earnedTrophies['silver'] : 0;
    $gold = isset($earnedTrophies['gold']) && is_numeric($earnedTrophies['gold']) ? (int) $earnedTrophies['gold'] : 0;
    $platinum = isset(
        $earnedTrophies['platinum']
    ) && is_numeric($earnedTrophies['platinum']) ? (int) $earnedTrophies['platinum'] : 0;
    $totalTrophies = $bronze + $silver + $gold + $platinum;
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
        <title>Admin ~ PSN Player Lookup</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <h1 class="h3 mb-3">PSN Player Lookup</h1>
            <p class="text-body-secondary">Look up a player profile directly from Sony PSN.</p>
            <form method="get" class="mb-4" action="">
                <div class="mb-2">
                    <label for="onlineId" class="form-label">Online ID</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="onlineId" name="onlineId"
                            value="<?= Html::escape($onlineId); ?>" maxlength="16" placeholder="PSN online ID"
                            autocomplete="off">
                        <button class="btn btn-primary" type="submit">Lookup</button>
                    </div>
                </div>
            </form>
            <?php if ($errorMessage !== null) { ?>
                <div class="alert alert-warning" role="alert">
                    <?= Html::escape($errorMessage); ?>
                </div>
            <?php } elseif ($normalizedOnlineId !== '' && $result === null) { ?>
                <div class="alert alert-info" role="alert">
                    No profile data was returned for "<?= Html::escape($normalizedOnlineId); ?>".
                </div>
            <?php } ?>
            <?php if ($decodedNpId !== null || $npCountry !== null) { ?>
                <div class="card mb-4">
                    <div class="card-body">
                        <dl class="row mb-0">
                            <?php if ($decodedNpId !== null) { ?>
                                <dt class="col-sm-3">Decoded NP ID</dt>
                                <dd class="col-sm-9"><code><?= Html::escape($decodedNpId); ?></code></dd>
                            <?php } ?>
                            <?php if ($npCountry !== null) { ?>
                                <dt class="col-sm-3">Country</dt>
                                <dd class="col-sm-9"><?= Html::escape($npCountry); ?></dd>
                            <?php } ?>
                        </dl>
                    </div>
                </div>
            <?php } ?>
            <?php if ($trophySummary !== null) { ?>
                <div class="card mb-4">
                    <div class="card-body">
                        <h2 class="h5">Trophy Summary</h2>
                        <dl class="row mb-0">
                            <?php if ($totalTrophies !== null) { ?>
                                <dt class="col-sm-3">Total Trophies</dt>
                                <dd class="col-sm-9"><?= number_format($totalTrophies); ?></dd>
                            <?php } ?>
                            <?php if (
                                isset($trophySummary['trophyLevel'])
                                && is_numeric($trophySummary['trophyLevel'])
) { ?>
                                <dt class="col-sm-3">Trophy Level</dt>
                                <dd class="col-sm-9"><?= number_format((int) $trophySummary['trophyLevel']); ?></dd>
                            <?php } ?>
                            <?php if (isset($trophySummary['progress']) && is_numeric($trophySummary['progress'])) { ?>
                                <dt class="col-sm-3">Progress</dt>
                                <dd class="col-sm-9"><?= number_format((int) $trophySummary['progress']); ?>%</dd>
                            <?php } ?>
                        </dl>
                    </div>
                </div>
            <?php } ?>
            <?php if (is_array($result)) { ?>
                <div class="card">
                    <div class="card-body">
                        <pre class="mb-0 text-white-50"><?php
                            $json = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                            echo Html::escape($json === false ? 'Unable to encode response.' : $json);
                        ?></pre>
                    </div>
                </div>
            <?php } ?>
        </div>
    </body>
</html>
