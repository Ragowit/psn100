<?php

declare(strict_types=1);

use PSN100\Admin\IgdbStatusService;
use PSN100\Admin\IgdbUnlinkedSort;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\Igdb\IgdbMatchResult;
use PSN100\Paginator;
use PSN100\RequestParameter;
use PSN100\RouteName;
use PSN100\Slug;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$statusService = new IgdbStatusService($database);
$now = $statusService->now();
$unlinkedCount = $statusService->summary()->unlinkedLists();

$sort = IgdbUnlinkedSort::fromQuery($_GET['sort'] ?? null);
$paginator = new Paginator(
    RequestParameter::toPage($_GET['page'] ?? null),
    $unlinkedCount,
    IgdbStatusService::UNLINKED_PER_PAGE
);
$unlinkedLists = $statusService->unlinkedLists($sort, $paginator);

$sortUrl = static fn(IgdbUnlinkedSort $sort): string => '/admin/igdb-unlinked.php?'
    . http_build_query(['sort' => $sort->value]);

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
                        href="<?= Html::escape($sortUrl(IgdbUnlinkedSort::Newest)); ?>">Not linked
                        (<?= number_format($unlinkedCount); ?>)</a>
                </li>
            </ul>

            <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                <?php foreach (IgdbUnlinkedSort::cases() as $sortOption) { ?>
                    <?php $buttonClass = $sortOption === $sort ? 'btn-primary' : 'btn-outline-secondary'; ?>
                    <a class="btn btn-sm <?= $buttonClass; ?>"
                        href="<?= Html::escape($sortUrl($sortOption)); ?>"><?=
                            Html::escape($sortOption->label());
                        ?></a>
                <?php } ?>
                <span class="ms-auto small text-body-secondary">
                    Page <?= number_format($paginator->getCurrentPage()); ?> of
                    <?= number_format($paginator->getLastPage()); ?>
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
                            $gamePath = RouteName::Game->getPath(Slug::create($unlinked->gameId, $unlinked->name));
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

            <?= $paginationRenderer->render($paginator, ['sort' => $sort->value], 'Pages'); ?>
        </div>
    </body>
</html>
