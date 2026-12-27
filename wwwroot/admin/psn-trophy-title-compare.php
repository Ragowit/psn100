<?php

declare(strict_types=1);

use PSN100\Admin\PsnTrophyTitleComparisonRequestHandler;
use PSN100\Admin\PsnTrophyTitleComparisonService;
use PSN100\Admin\PsnTrophyTitleComparisonSource;
use PSN100\BootstrapAssets;
use PSN100\Html;

require_once __DIR__ . '/bootstrap.php';
require_once '../vendor/autoload.php';

$accountId = (string) ($_GET['accountId'] ?? '');
$source = (string) ($_GET['source'] ?? PsnTrophyTitleComparisonSource::Direct->value);
$service = PsnTrophyTitleComparisonService::fromDatabase($database);
$handledRequest = PsnTrophyTitleComparisonRequestHandler::handle($service, $accountId, $source);

$normalizedAccountId = $handledRequest->getNormalizedAccountId();
$normalizedSource = $handledRequest->getNormalizedSource();
$result = $handledRequest->getResult();
$errorMessage = $handledRequest->getErrorMessage();
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Trophy Title Compare</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <h1 class="h3 mb-3">PSN Trophy Title Compare</h1>
            <p class="text-body-secondary">Fetch all trophy titles for an account ID using a selectable source.</p>
            <form method="get" class="mb-4" action="">
                <div class="mb-2">
                    <label for="accountId" class="form-label">Account ID</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="accountId" name="accountId"
                            value="<?= Html::escape($accountId); ?>" placeholder="e.g. 1234567890123456789"
                            autocomplete="off" inputmode="numeric">
                        <button class="btn btn-primary" type="submit">Fetch</button>
                    </div>
                </div>
                <div class="mb-2">
                    <span class="form-label d-block">Source</span>
                    <div class="btn-group" role="group" aria-label="Source toggle">
                        <input type="radio" class="btn-check" name="source" id="source-direct"
                            value="<?= Html::escape(PsnTrophyTitleComparisonSource::Direct->value); ?>"
                            autocomplete="off" <?=
                                $normalizedSource === PsnTrophyTitleComparisonSource::Direct->value ? 'checked' : '';
                            ?>>
                        <label class="btn btn-outline-secondary"
                            for="source-direct"><?=
                                Html::escape(PsnTrophyTitleComparisonSource::Direct->label());
                            ?></label>

                        <input type="radio" class="btn-check" name="source" id="source-tustin"
                            value="<?= Html::escape(PsnTrophyTitleComparisonSource::Tustin->value); ?>"
                            autocomplete="off" <?=
                                $normalizedSource === PsnTrophyTitleComparisonSource::Tustin->value ? 'checked' : '';
                            ?>>
                        <label class="btn btn-outline-secondary"
                            for="source-tustin"><?=
                                Html::escape(PsnTrophyTitleComparisonSource::Tustin->label());
                            ?></label>
                    </div>
                </div>
            </form>
            <?php if ($errorMessage !== null) { ?>
                <div class="alert alert-warning" role="alert">
                    <?= Html::escape($errorMessage); ?>
                </div>
            <?php } elseif ($normalizedAccountId !== '' && $result === null) { ?>
                <div class="alert alert-info" role="alert">
                    No data was returned for account ID "<?= Html::escape($normalizedAccountId); ?>".
                </div>
            <?php } ?>
            <?php if (is_array($result)) { ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-body">
                                <?php
                                $selectedSource = PsnTrophyTitleComparisonSource::tryFrom($normalizedSource)
                                    ?? PsnTrophyTitleComparisonSource::Direct;
                                ?>
                                <h2 class="h5"><?= Html::escape($selectedSource->label()); ?></h2>
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">Titles fetched</dt>
                                    <dd class="col-sm-7"><?=
                                        Html::escape((string) ($result['result']['count'] ?? 0));
                                    ?></dd>
                                    <?php if ($normalizedSource === PsnTrophyTitleComparisonSource::Direct->value) { ?>
                                        <dt class="col-sm-5">Pages fetched</dt>
                                        <dd class="col-sm-7"><?=
                                            Html::escape((string) ($result['result']['pagesFetched'] ?? 0));
                                        ?></dd>
                                        <dt class="col-sm-5">Total item count</dt>
                                        <dd class="col-sm-7"><?=
                                            Html::escape((string) ($result['result']['totalItemCount'] ?? 'n/a'));
                                        ?></dd>
                                    <?php } ?>
                                    <dt class="col-sm-5">Duration (ms)</dt>
                                    <dd class="col-sm-7"><?=
                                        Html::escape((string) ($result['result']['durationMs'] ?? 0));
                                    ?></dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="alert alert-secondary" role="alert">
                    Full payload rendering is intentionally disabled on this page to avoid response-size timeouts.
                    This lookup still fetches <strong>all titles</strong> from the selected source.
                </div>
            <?php } ?>
        </div>
    </body>
</html>
