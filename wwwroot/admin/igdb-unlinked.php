<?php

declare(strict_types=1);

use PSN100\Admin\IgdbStatusService;
use PSN100\Admin\IgdbUnlinkedSort;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\Igdb\IgdbMatchResult;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$statusService = new IgdbStatusService($database);
$now = $statusService->now();
$unlinkedCount = $statusService->summary()->unlinkedLists();

$sort = IgdbUnlinkedSort::fromQuery($_GET['sort'] ?? null);
$pageCount = max(1, (int) ceil($unlinkedCount / IgdbStatusService::UNLINKED_PER_PAGE));
$page = isset($_GET['page']) && is_string($_GET['page']) && ctype_digit($_GET['page'])
    ? max(1, min((int) $_GET['page'], $pageCount))
    : 1;
$unlinkedLists = $statusService->unlinkedLists($sort, $page);

$pageUrl = static fn(IgdbUnlinkedSort $sort, int $page): string => '/admin/igdb-unlinked.php?'
    . http_build_query(['sort' => $sort->value, 'page' => $page]);
$pageLinks = [
    ['First', 1],
    ['Previous', $page - 1],
    ['Next', $page + 1],
    ['Last', $pageCount],
];

$resultLabels = [
    IgdbMatchResult::Linked->value => ['Linked', 'text-bg-success'],
    IgdbMatchResult::NoMatch->value => ['No match', 'text-bg-secondary'],
    IgdbMatchResult::Ambiguous->value => ['Several matches', 'text-bg-warning'],
    IgdbMatchResult::Rejected->value => ['Match rejected before', 'text-bg-danger'],
];

$renderDate = static function (?DateTimeImmutable $time): string {
    if ($time === null) {
        return '';
    }

    return '<time class="js-localized-datetime" datetime="' . Html::escape($time->format(DATE_ATOM)) . '">'
        . Html::escape($time->format('Y-m-d H:i')) . ' UTC</time>';
};
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ IGDB Status ~ Not linked</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/localized-date-formatter.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <h1 class="h4">IGDB Status</h1>
            <p class="text-body-secondary">
                Trophy lists without an IGDB link. Lists merged into another are left out; the list they were merged
                into is shown instead. The ID is the order the lists were added in, as the "Added" sort on /game;
                "Most owners first" puts the lists most players have first. Open "link" to set the IGDB ID.
            </p>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link" href="/admin/igdb-status.php">Overview</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" aria-current="page"
                        href="<?= Html::escape($pageUrl(IgdbUnlinkedSort::Newest, 1)); ?>">Not linked
                        (<?= number_format($unlinkedCount); ?>)</a>
                </li>
            </ul>

            <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                <?php foreach (IgdbUnlinkedSort::cases() as $sortOption) { ?>
                    <?php $buttonClass = $sortOption === $sort ? 'btn-primary' : 'btn-outline-secondary'; ?>
                    <a class="btn btn-sm <?= $buttonClass; ?>"
                        href="<?= Html::escape($pageUrl($sortOption, 1)); ?>"><?=
                            Html::escape($sortOption->label());
                        ?></a>
                <?php } ?>
                <span class="ms-auto small text-body-secondary">
                    Page <?= number_format($page); ?> of <?= number_format($pageCount); ?>
                </span>
            </div>

            <?php if ($unlinkedLists === []) { ?>
                <p>Every trophy list is linked.</p>
            <?php } else { ?>
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th class="text-end">ID</th>
                            <th>Trophy list</th>
                            <th class="text-end">Owners</th>
                            <th>Latest automatic attempt</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($unlinkedLists as $unlinked) { ?>
                            <?php
                            $gamePath = '/game/' . $unlinked->gameId . '-' . $utility->slugify($unlinked->name);
                            $result = $unlinked->lastResult === null
                                ? null
                                : $resultLabels[$unlinked->lastResult->value];
                            ?>
                            <tr>
                                <td class="text-end"><?= $unlinked->gameId; ?></td>
                                <td>
                                    <a href="<?= Html::escape($gamePath); ?>" target="_blank"
                                        rel="noopener"><?= Html::escape($unlinked->name); ?></a>
                                    <span class="badge text-bg-primary"><?= Html::escape($unlinked->platform); ?></span>
                                    <?php if ($unlinked->status->isUnavailable()) { ?>
                                        <span class="badge text-bg-warning"><?=
                                            Html::escape($unlinked->status->statusText());
                                        ?></span>
                                    <?php } ?>
                                    <?php if ($unlinked->hasOpenSubmission) { ?>
                                        <a class="badge text-bg-info" href="/admin/igdb.php">visitor suggestion</a>
                                    <?php } ?>
                                </td>
                                <td class="text-end"><?= number_format($unlinked->owners); ?></td>
                                <td class="small">
                                    <?php if ($result === null) { ?>
                                        <span class="text-body-secondary">not tried yet</span>
                                    <?php } else { ?>
                                        <span class="badge <?= $result[1]; ?>"><?= Html::escape($result[0]); ?></span>
                                        <?= $renderDate($unlinked->lastAttemptAt); ?>
                                    <?php } ?>
                                </td>
                                <td><a href="/admin/detail.php?game=<?= $unlinked->gameId; ?>">link</a></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>

            <nav aria-label="Pages">
                <ul class="pagination pagination-sm">
                    <?php foreach ($pageLinks as [$pageLabel, $targetPage]) { ?>
                        <?php $disabled = $targetPage < 1 || $targetPage > $pageCount || $targetPage === $page; ?>
                        <li class="page-item<?= $disabled ? ' disabled' : ''; ?>">
                            <a class="page-link"
                                href="<?= Html::escape($pageUrl($sort, max(1, min($targetPage, $pageCount)))); ?>"><?=
                                    $pageLabel;
                                ?></a>
                        </li>
                    <?php } ?>
                </ul>
            </nav>
        </div>
    </body>
</html>
