<?php

declare(strict_types=1);

use PSN100\Admin\MergeDifference;
use PSN100\Admin\MergeDifferenceService;
use PSN100\Admin\MergeDifferenceStep;
use PSN100\Admin\MergeDifferenceTab;
use PSN100\Admin\MergeDifferenceVersion;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\Merge\VersionDifferenceFinder;
use PSN100\Paginator;
use PSN100\RequestParameter;
use PSN100\RouteName;
use PSN100\Slug;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$comparisons = new VersionDifferenceFinder($database)->find();
$lists = [];

foreach (MergeDifferenceTab::cases() as $tab) {
    $lists[$tab->value] = array_filter($comparisons, $tab->contains(...));
}

$activeTab = MergeDifferenceTab::fromQuery($_GET['show'] ?? null);
$list = $lists[$activeTab->value];
$paginator = new Paginator(
    RequestParameter::toPage($_GET['page'] ?? null),
    count($list),
    MergeDifferenceService::GAMES_PER_PAGE
);
$games = new MergeDifferenceService($database)->describe(
    array_slice($list, $paginator->getOffset(), $paginator->getLimit())
);

$renderStep = static function (
    MergeDifferenceStep $step,
    MergeDifference $game,
    ?MergeDifferenceVersion $version = null,
): string {
    $url = match ($step) {
        MergeDifferenceStep::MergeAgain, MergeDifferenceStep::Compare => '/admin/merge.php?' . http_build_query([
            'parent' => $game->gameId,
            'child' => $version?->gameId,
            'method' => $version?->mergeMethod?->value,
        ]) . '#merge',
        MergeDifferenceStep::Copy => '/admin/copy.php?' . http_build_query([
            'child' => $version?->gameId,
            'parent' => $game->gameId,
        ]),
        MergeDifferenceStep::Rescan => '/admin/rescan.php?game=' . $version?->gameId,
        MergeDifferenceStep::Split => '/admin/split.php?' . http_build_query([
            'version' => $version?->gameId,
            'obsolete' => $version?->splitOutcome?->value,
        ]),
        MergeDifferenceStep::CloneAgain => '/admin/split.php?game=' . $game->gameId . '#delete',
    };

    return '<a href="' . Html::escape($url) . '">' . Html::escape($step->label()) . '</a>';
};

$renderTrophies = static function (array $namesByGroup, string $note = ''): string {
    if ($namesByGroup === []) {
        return '';
    }

    $html = '<details><summary>' . number_format(array_sum(array_map(count(...), $namesByGroup)))
        . Html::escape($note) . '</summary>';

    foreach ($namesByGroup as $group => $names) {
        $html .= '<strong>' . Html::escape((string) $group) . ':</strong> ' . Html::escape(implode(', ', $names))
            . '<br>';
    }

    return $html . '</details>';
};

$renderDate = static fn(?DateTimeImmutable $time): string => $time === null
    ? 'not known'
    : '<time class="js-localized-datetime" datetime="' . Html::escape($time->format(DATE_ATOM)) . '">'
        . Html::escape($time->format('Y-m-d H:i')) . ' UTC</time>';
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Merge Differences</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/localized-date-formatter.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <h1 class="h4">Merge Differences</h1>
            <p class="text-body-secondary">
                Merged games whose versions don't have the same trophies. The games with the newest trophies are first.
            </p>

            <ul class="nav nav-tabs mb-3">
                <?php foreach (MergeDifferenceTab::cases() as $tab) { ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $tab === $activeTab ? ' active' : ''; ?>"
                            <?= $tab === $activeTab ? 'aria-current="page"' : ''; ?>
                            href="/admin/merge-differences.php?show=<?= Html::escape($tab->value); ?>"><?=
                                Html::escape($tab->label());
                            ?> (<?= number_format(count($lists[$tab->value])); ?>)</a>
                    </li>
                <?php } ?>
            </ul>

            <p><?= Html::escape($activeTab->description()); ?></p>

            <?php if ($games === []) { ?>
                <p>There are no such games.</p>
            <?php } else { ?>
                <ul class="small text-body-secondary">
                    <?php foreach (MergeDifferenceStep::cases() as $step) { ?>
                        <li><strong><?= Html::escape($step->label()); ?></strong>: <?=
                            Html::escape($step->explanation());
                        ?></li>
                    <?php } ?>
                </ul>

                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th class="text-end">ID</th>
                            <th>Game</th>
                            <th>Trophies</th>
                            <th class="text-end">Owners</th>
                            <th>New</th>
                            <th>Missing</th>
                            <th>Changed</th>
                            <th>Compared with Sony</th>
                            <th>Next step</th>
                        </tr>
                    </thead>
                    <?php foreach ($games as $game) { ?>
                        <?php $gamePath = RouteName::Game->getPath(Slug::create($game->gameId, $game->name)); ?>
                        <tbody>
                            <tr class="table-active">
                                <td class="text-end"><?= $game->gameId; ?></td>
                                <td>
                                    <a href="<?= Html::escape($gamePath); ?>" target="_blank"
                                        rel="noopener"><?= Html::escape($game->name); ?></a>
                                    <span class="badge text-bg-primary"><?= Html::escape($game->platform); ?></span>
                                    <?php if ($game->status->isUnavailable()) { ?>
                                        <span class="badge text-bg-warning"><?=
                                            Html::escape($game->status->statusText());
                                        ?></span>
                                    <?php } ?>
                                </td>
                                <td class="text-nowrap"><?= $game->trophies->render(); ?></td>
                                <td class="text-end"><?= number_format($game->owners); ?></td>
                                <td></td>
                                <td class="small">
                                    <?= $renderTrophies($game->unusedTrophies); ?>
                                    <?= $renderTrophies($game->duplicateTrophies, ' twice'); ?>
                                </td>
                                <td></td>
                                <td></td>
                                <td>
                                    <?= $game->step === null ? '' : $renderStep($game->step, $game); ?>
                                </td>
                            </tr>
                            <?php foreach ($game->versions as $version) { ?>
                                <tr>
                                    <td class="text-end"><?= $version->gameId; ?></td>
                                    <td>
                                        <a href="/admin/detail.php?game=<?= $version->gameId; ?>"><?=
                                            Html::escape($version->name);
                                        ?></a>
                                        <?php if ($version->region !== null) { ?>
                                            <span class="badge text-bg-primary"><?=
                                                Html::escape($version->region);
                                            ?></span>
                                        <?php } ?>
                                        <span class="badge text-bg-primary"><?=
                                            Html::escape($version->platform);
                                        ?></span>
                                    </td>
                                    <td class="text-nowrap"><?= $version->trophies->render(); ?></td>
                                    <td class="text-end"><?= number_format($version->owners); ?></td>
                                    <td class="small"><?= $renderTrophies($version->newTrophies); ?></td>
                                    <td class="small">
                                        <?= $renderTrophies($version->missingTrophies); ?>
                                        <?= $renderTrophies($version->doubledTrophies, ' merged into one'); ?>
                                        <?= $version->lacksNewTrophies ? 'the new trophies' : ''; ?>
                                    </td>
                                    <td class="small"><?= $renderDate($version->changedAt); ?></td>
                                    <td class="small"><?= $renderDate($version->verifiedAt); ?></td>
                                    <td>
                                        <?= $version->step === null
                                            ? ''
                                            : $renderStep($version->step, $game, $version); ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    <?php } ?>
                </table>
            <?php } ?>

            <?= $paginationRenderer->render($paginator, ['show' => $activeTab->value], 'Pages'); ?>
        </div>
    </body>
</html>
