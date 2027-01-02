<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayer;
use PSN100\GameNavigationRenderer;
use PSN100\History\GameHistory;
use PSN100\History\HistoryRenderer;
use PSN100\Html;
use PSN100\Image\PsnImageType;
use PSN100\PageMetaData;
use PSN100\RouteName;

/**
 * How the trophies of a game have changed.
 *
 * @var PDO $database
 * @var RouteName $route
 * @var GameDetails $game
 * @var GamePlayer|null $gamePlayer whose trophies the header shows
 */

$versions = new GameHistory($database)->findVersions($game->id);
$renderer = new HistoryRenderer($game);

$title = "{$game->name} Trophy Data History ~ PSN 100%";
$metaData = new PageMetaData(
    title: "{$game->name} Trophy Data History",
    description: "Version history and trophy data changes for {$game->name}",
    image: $game->getIconPath(),
    url: $route->getPath($game->getSlug())
);
require_once 'header.php';
?>
<main class="container">
    <style>
        .history-diff {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .history-diff__previous,
        .history-diff__current {
            border-radius: var(--bs-border-radius);
            padding: 0.375rem 0.5rem;
            /* Keeps its hidden text inside of the table, or the page gets wider than the screen of a phone. */
            position: relative;
        }

        .history-diff__previous {
            background-color: var(--bs-danger-bg-subtle);
            color: var(--bs-danger-text-emphasis);
        }

        .history-diff__current {
            background-color: var(--bs-success-bg-subtle);
            color: var(--bs-success-text-emphasis);
        }

        .history-diff__previous img {
            border: 2px solid var(--bs-danger);
        }

        .history-diff__current img {
            border: 2px solid var(--bs-success);
        }

        .history-diff__empty {
            display: inline-block;
            opacity: 0.75;
        }

        .history-highlight {
            border-radius: var(--bs-border-radius-sm);
            box-decoration-break: clone;
            display: inline;
            margin: 0 -0.05rem;
            padding: 0.05rem 0.15rem;
        }

        .history-highlight--removed {
            background-color: var(--bs-danger-border-subtle);
            color: var(--bs-danger-text-emphasis);
        }

        .history-highlight--added {
            background-color: var(--bs-success-border-subtle);
            color: var(--bs-success-text-emphasis);
        }
    </style>
    <?php require_once 'game_header.php'; ?>

    <div class="p-3 mb-3 text-center">
        <?= new GameNavigationRenderer()->render($route, $game->getSlug(), $gamePlayer?->onlineId); ?>
    </div>

    <div class="bg-body-tertiary p-3 rounded mb-3">
        <?php if ($versions === []) { ?>
            <div class="alert alert-info mb-0">No trophy data history has been recorded for this game yet.</div>
        <?php } ?>
        <div class="vstack gap-3">
            <?php foreach ($versions as $version) { ?>
                <div class="card">
                    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <span class="fw-semibold">
                            Version <?= Html::escape((string) ($version->setVersion->current ?? 'Unknown')); ?>
                            <?php if ($version->setVersion->isChanged()) { ?>
                                <span class="badge text-bg-success ms-2">New</span>
                            <?php } ?>
                        </span>
                        <time class="text-body-secondary small js-localized-datetime"
                            datetime="<?= $version->discoveredAt->format(DATE_ATOM); ?>"
                            data-show-timezone="1">
                            <?= $version->discoveredAt->format('Y-m-d H:i:s'); ?> UTC
                        </time>
                    </div>

                    <div class="card-body">
                        <?php if ($version->icon->isChanged() || $version->detail->isChanged()) { ?>
                            <div class="row g-3 align-items-start mb-3">
                                <?php if ($version->icon->isChanged()) { ?>
                                    <div class="col-12 col-md-4 col-lg-3 text-center"><?=
                                        $renderer->renderIconChange($version->icon, PsnImageType::Title, $game->name);
                                    ?></div>
                                <?php } ?>
                                <?php if ($version->detail->isChanged()) { ?>
                                    <div class="col-12 col-md"><?=
                                        $renderer->renderTextChange($version->detail);
                                    ?></div>
                                <?php } ?>
                            </div>
                        <?php } ?>

                        <?php if ($version->groups !== []) { ?>
                            <h2 class="h5">Trophy Groups</h2>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col">Group</th>
                                            <th scope="col">Name</th>
                                            <th scope="col">Detail</th>
                                            <th scope="col" class="text-center">Icon</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($version->groups as $group) { ?>
                                            <tr class="<?= $group->isNew() ? 'table-success' : ''; ?>">
                                                <td>
                                                    <span class="badge text-bg-secondary"><?=
                                                        Html::escape($group->id);
                                                    ?></span>
                                                </td>
                                                <td><?= $renderer->renderText($group->name); ?></td>
                                                <td><?= $renderer->renderText($group->detail); ?></td>
                                                <td class="text-center">
                                                    <?= $renderer->renderIcon(
                                                        $group->icon,
                                                        PsnImageType::Group,
                                                        (string) $group->name->current
                                                    ); ?>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php } ?>

                        <?php if ($version->trophies !== []) { ?>
                            <h2 class="h5">Trophies</h2>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col">Group</th>
                                            <th scope="col">#</th>
                                            <th scope="col">Name</th>
                                            <th scope="col">Detail</th>
                                            <th scope="col">Target</th>
                                            <th scope="col" class="text-center">Icon</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($version->trophies as $trophy) { ?>
                                            <?php
                                            $warning = $trophy->status->warningMessage();
                                            $values = [$trophy->name, $trophy->detail, $trophy->target];
                                            ?>
                                            <tr class="<?= $trophy->isNew() ? 'table-success' : ''; ?>">
                                                <td>
                                                    <span class="badge text-bg-secondary"><?=
                                                        Html::escape($trophy->groupId);
                                                    ?></span>
                                                </td>
                                                <td>
                                                    <?php if ($warning === null) { ?>
                                                        <?= $trophy->orderId; ?>
                                                    <?php } else { ?>
                                                        <span class="badge text-bg-warning"
                                                            title="<?= Html::escape($warning); ?>"><?=
                                                                $trophy->orderId;
                                                            ?></span>
                                                    <?php } ?>
                                                </td>
                                                <?php foreach ($values as $value) { ?>
                                                    <td class="<?= $value->isChanged() ? 'table-success' : ''; ?>"><?=
                                                        $renderer->renderText($value);
                                                    ?></td>
                                                <?php } ?>
                                                <td class="text-center">
                                                    <?= $renderer->renderIcon(
                                                        $trophy->icon,
                                                        PsnImageType::Trophy,
                                                        (string) $trophy->name->current
                                                    ); ?>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
</main>

<?php require_once 'footer.php'; ?>
