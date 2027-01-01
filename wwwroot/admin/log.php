<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\LogPage;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$result = LogPage::fromDatabase($database)->handle(AdminRequest::fromGlobals($_SERVER, $_POST), $_GET);
$pagination = $result->paginator->getLastPage() > 1
    ? $paginationRenderer->render($result->paginator, [], 'Log pagination')
    : '';
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Logs</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/localized-date-formatter.js')); ?>" defer></script>
        <script src="<?= Html::escape(StaticAsset::url('/js/admin-log-bulk-actions.js')); ?>" defer></script>
    </head>
    <body>
        <div class="container py-4">
            <div class="mb-3">
                <a href="/admin/">Back</a>
            </div>

            <?= $result->notice?->render(); ?>

            <?= $pagination; ?>

            <?php if ($result->entries === []) { ?>
                <div class="alert alert-info">No log entries found.</div>
            <?php } else { ?>
                <form method="post" id="log-entries-form">
                    <?php AdminBootstrap::renderCsrfField(); ?>
                    <div class="d-flex justify-content-end align-items-center mb-2 gap-2">
                        <button type="submit" name="delete_selected" value="1" class="btn btn-sm btn-danger"
                            id="delete-selected-button" disabled>
                            Delete selected
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-striped table-bordered align-middle table-sm">
                            <thead>
                                <tr>
                                    <th scope="col" class="text-center" style="width: 3rem;">
                                        <input type="checkbox" class="form-check-input" id="select-all-log-entries">
                                    </th>
                                    <th scope="col" style="width: 6rem;">ID</th>
                                    <th scope="col" style="width: 14rem;">Time</th>
                                    <th scope="col">Message</th>
                                    <th scope="col" class="text-center" style="width: 6rem;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($result->entries as $entry) { ?>
                                    <tr>
                                        <td class="text-center">
                                            <input
                                                type="checkbox"
                                                class="form-check-input js-log-checkbox"
                                                name="delete_ids[]"
                                                value="<?= $entry->id; ?>"
                                                aria-label="Select log entry #<?= $entry->id; ?>"
                                            >
                                        </td>
                                        <td class="text-nowrap">#<?= $entry->id; ?></td>
                                        <td>
                                            <time class="small text-body-secondary js-localized-datetime"
                                                datetime="<?= Html::escape($entry->time->format(DATE_ATOM)); ?>">
                                                <?= Html::escape($entry->time->format('Y-m-d H:i:s')); ?>
                                            </time>
                                        </td>
                                        <td><?= $entry->messageHtml; ?></td>
                                        <td class="text-center">
                                            <button
                                                type="submit"
                                                name="delete_id"
                                                value="<?= $entry->id; ?>"
                                                class="btn btn-sm btn-danger js-log-delete-button"
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </form>
            <?php } ?>

            <?= $pagination; ?>
        </div>
    </body>
</html>
