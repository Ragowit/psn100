<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\PlayerQueueAdminAction;
use PSN100\Admin\PlayerQueueAdminPage;
use PSN100\Admin\PlayerQueueAdminService;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\PlayerQueueService;
use PSN100\RouteName;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$playerQueuePage = new PlayerQueueAdminPage(new PlayerQueueAdminService($database));
$pageResult = $playerQueuePage->handle(AdminRequest::fromGlobals($_SERVER ?? [], $_POST ?? []));

$entries = $pageResult->getEntries();
$summary = $pageResult->getSummary();
$oldestRequestTime = $summary->getOldestRequestTime();
$successMessage = $pageResult->getSuccessMessage();
$errorMessage = $pageResult->getErrorMessage();
$ipLimit = PlayerQueueService::MAX_QUEUE_SUBMISSIONS_PER_IP;
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Player Queue</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/localized-date-formatter.js')); ?>" defer></script>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-queue-actions.js')); ?>" defer></script>
    </head>
    <body>
        <div class="container-fluid p-4">
            <div class="mb-3 d-flex gap-3">
                <a href="/admin/">Back</a>
                <a href="/admin/queue.php">Refresh</a>
            </div>

            <?php if ($successMessage !== null) { ?>
                <div class="alert alert-success" role="alert">
                    <?= Html::escape($successMessage); ?>
                </div>
            <?php } ?>

            <?php if ($errorMessage !== null) { ?>
                <div class="alert alert-warning" role="alert">
                    <?= Html::escape($errorMessage); ?>
                </div>
            <?php } ?>

            <p>
                <strong><?= Html::escape((string) $summary->getTotalEntries()); ?></strong>
                <?= $summary->getTotalEntries() === 1 ? 'player' : 'players'; ?> in the queue from
                <strong><?= Html::escape((string) $summary->getDistinctIpAddresses()); ?></strong>
                <?= $summary->getDistinctIpAddresses() === 1 ? 'IP address' : 'IP addresses'; ?>.
                <?php if ($oldestRequestTime !== null) { ?>
                    Oldest request:
                    <time class="js-localized-datetime"
                        datetime="<?= Html::escape($oldestRequestTime->format(DATE_ATOM)); ?>"><?=
                            Html::escape($oldestRequestTime->format('Y-m-d H:i:s'));
                        ?></time>.
                <?php } ?>
            </p>

            <?php if ($pageResult->isTruncated()) { ?>
                <div class="alert alert-info" role="alert">
                    Showing the first <?= Html::escape((string) count($entries)); ?> entries.
                </div>
            <?php } ?>

            <?php if ($entries === []) { ?>
                <div class="alert alert-info" role="alert">The queue is empty.</div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered table-sm align-middle">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">PSN name</th>
                                <th scope="col">Requested</th>
                                <th scope="col">IP address</th>
                                <th scope="col">Player</th>
                                <th scope="col">Scanning</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($entries as $entry) { ?>
                                <?php
                                $onlineId = $entry->getOnlineId();
                                $ipAddress = $entry->getIpAddress();
                                $ipCount = $entry->getIpSubmissionCount();
                                $statusLabel = $entry->getPlayerStatusLabel();
                                $scanningWorkerId = $entry->getScanningWorkerId();
                                $requestTime = $entry->getRequestTime();
                                ?>
                                <tr>
                                    <td class="text-nowrap"><?= Html::escape((string) $entry->getPosition()); ?></td>
                                    <td class="text-nowrap">
                                        <?php if ($entry->isKnownPlayer()) { ?>
                                            <a href="<?= Html::escape(RouteName::Player->getPath($onlineId)); ?>"><?=
                                                Html::escape($onlineId);
                                            ?></a>
                                        <?php } else { ?>
                                            <?= Html::escape($onlineId); ?>
                                        <?php } ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <time class="js-localized-datetime"
                                            datetime="<?= Html::escape($requestTime->format(DATE_ATOM)); ?>"><?=
                                                Html::escape($requestTime->format('Y-m-d H:i:s'));
                                            ?></time>
                                    </td>
                                    <td class="text-nowrap">
                                        <code><?= Html::escape($ipAddress); ?></code>
                                        <?php if ($ipCount > 1) { ?>
                                            <span class="badge <?=
                                                $ipCount >= $ipLimit ? 'text-bg-danger' : 'text-bg-secondary';
                                            ?>"
                                                title="Queue entries from this IP address (limit <?=
                                                    Html::escape((string) $ipLimit);
                                                ?>)"><?= Html::escape((string) $ipCount); ?></span>
                                        <?php } ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <?php if ($statusLabel === null) { ?>
                                            <span class="text-body-secondary">New to the site</span>
                                        <?php } else { ?>
                                            <?= Html::escape($statusLabel); ?>
                                        <?php } ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <?php if ($scanningWorkerId !== null) { ?>
                                            <a href="/admin/workers.php">Worker #<?=
                                                Html::escape((string) $scanningWorkerId);
                                            ?></a>
                                        <?php } else { ?>
                                            <span class="text-body-secondary">—</span>
                                        <?php } ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <form method="post" class="d-inline js-queue-action-form"
                                            data-confirm="<?=
                                                Html::escape('Remove ' . $onlineId . ' from the queue?');
                                            ?>">
                                            <?php AdminBootstrap::renderCsrfField(); ?>
                                            <input type="hidden" name="action"
                                                value="<?=
                                                    Html::escape(PlayerQueueAdminAction::RemoveEntry->value);
                                                ?>">
                                            <input type="hidden" name="online_id"
                                                value="<?= Html::escape($onlineId); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                        <?php if ($ipCount > 1) { ?>
                                            <form method="post" class="d-inline js-queue-action-form"
                                                data-confirm="<?= Html::escape(sprintf(
                                                    'Remove all %d entries from %s?',
                                                    $ipCount,
                                                    $ipAddress
                                                )); ?>">
                                                <?php AdminBootstrap::renderCsrfField(); ?>
                                                <input type="hidden" name="action"
                                                    value="<?=
                                                        Html::escape(PlayerQueueAdminAction::RemoveIpAddress->value);
                                                    ?>">
                                                <input type="hidden" name="ip_address"
                                                    value="<?= Html::escape($ipAddress); ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning">
                                                    Remove all from IP
                                                </button>
                                            </form>
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </body>
</html>
