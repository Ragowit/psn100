<?php

declare(strict_types=1);

use PSN100\GameHeaderService;
use PSN100\GameHistoryPage;
use PSN100\GameHistoryRenderer;
use PSN100\GameHistoryService;
use PSN100\GameNotFoundException;
use PSN100\GamePlayerProgressService;
use PSN100\GameService;
use PSN100\HistoryIconType;
use PSN100\Html;
use PSN100\Igdb\IgdbGameInfoService;

if (!isset($gameId)) {
    header('Location: /game/', true, 303);
    die();
}

$gameService = new GameService($database);
$gameHistoryService = new GameHistoryService($database);
$gameHeaderService = new GameHeaderService($database, igdbGameInfoService: new IgdbGameInfoService($database));

try {
    $gameHistoryPage = new GameHistoryPage(
        $gameService,
        $gameHistoryService,
        $gameHeaderService,
        $utility,
        (int) $gameId
    );
} catch (GameNotFoundException) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
}

$game = $gameHistoryPage->getGame();
$gameSlug = $game->getId() . '-' . $utility->slugify($game->getName());
$encodedGamePlayer = isset($player) ? '/' . rawurlencode((string) $player) : '';
$gameHeaderData = $gameHistoryPage->getGameHeaderData();
$gamePlayer = null;
if (isset($player)) {
    $playerProgressService = new GamePlayerProgressService($database);
    $accountId = $playerProgressService->getPlayerAccountId((string) $player);
    if ($accountId !== null) {
        $gamePlayer = $playerProgressService->getGamePlayer($game->getNpCommunicationId(), $accountId);
    }
}
$historyEntries = $gameHistoryPage->getHistoryEntries();
$metaData = $gameHistoryPage->createMetaData();
$title = $gameHistoryPage->getPageTitle();
$historyRenderer = new GameHistoryRenderer();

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
        }

        .history-diff__previous {
            background-color: var(--bs-danger-bg-subtle);
            color: var(--bs-danger-text-emphasis);
        }

        .history-diff__current {
            background-color: var(--bs-success-bg-subtle);
            color: var(--bs-success-text-emphasis);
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

    <div class="p-3">
        <div class="row">
            <div class="col-12 col-lg-3">
            </div>

            <div class="col-12 col-lg-6 mb-3 text-center">
                <div class="btn-group">
                    <a class="btn btn-outline-primary"
                        href="/game/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Trophies</a>
                    <a class="btn btn-outline-primary"
                        href="/game-leaderboard/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Leaderboard</a>
                    <a class="btn btn-outline-primary"
                        href="/game-recent-players/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Recent
                        Players</a>
                    <a class="btn btn-primary active"
                        href="/game-history/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">History</a>
                </div>
            </div>

            <div class="col-12 col-lg-3">
            </div>
        </div>
    </div>

    <div class="bg-body-tertiary p-3 rounded mb-3">
        <?php if ($historyEntries === []) { ?>
            <div class="alert alert-info mb-0">No trophy data history has been recorded for this game yet.</div>
        <?php } else { ?>
            <div class="vstack gap-3">
                <?php foreach ($historyEntries as $entry) { ?>
                    <div class="card">
                        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                            <div>
                                <?php
                                $titleChange = $entry['title'] ?? null;
                                $titleHighlights = $entry['titleHighlights'] ?? [
                                    'detail' => false,
                                    'icon_url' => false,
                                    'set_version' => false
                                ];
                                $hasTitleChanges = $entry['hasTitleChanges'] ?? false;
                                $titleIsNewRow = $entry['isTitleNewRow'] ?? false;
                                $setVersion = $titleChange['set_version'] ?? null;
                                $titleFieldDiffs = $entry['titleFieldDiffs'] ?? [];
                                ?>
                                <span class="fw-semibold">
                                    Version <?= Html::escape($setVersion ?? 'Unknown'); ?>
                                    <?php if ($titleHighlights['set_version'] ?? false) { ?>
                                        <span class="badge text-bg-success ms-2">New</span>
                                    <?php } ?>
                                </span>
                            </div>
                            <?php $discoveredAt = $entry['discoveredAt']; ?>
                            <time class="text-body-secondary small js-localized-datetime"
                                datetime="<?= Html::escape($discoveredAt->format(DATE_ATOM)); ?>"
                                data-show-timezone="1">
                                <?= Html::escape($discoveredAt->format('Y-m-d H:i:s')); ?> UTC
                            </time>
                        </div>
                        <div class="card-body">
                            <?php if (
                                $titleChange !== null
                                && $hasTitleChanges
                                && (($titleHighlights['detail'] ?? false) || ($titleHighlights['icon_url'] ?? false))
) { ?>
                                <div class="row g-3 align-items-start mb-3">
                                    <?php if ($titleHighlights['icon_url'] ?? false) { ?>
                                        <div class="col-12 col-md-4 col-lg-3">
                                            <?= $historyRenderer->renderIconDiff(
                                                $titleFieldDiffs['icon_url'] ?? null,
                                                $game,
                                                HistoryIconType::Title,
                                                $game->getName(),
                                                $titleIsNewRow
                                            ); ?>
                                        </div>
                                    <?php } ?>
                                    <?php if ($titleHighlights['detail'] ?? false) { ?>
                                        <div class="col-12
                                            <?= ($titleHighlights['icon_url'] ?? false) ? 'col-md-8 col-lg-9'
                                                : 'col-md-12'; ?>">
                                            <?= $historyRenderer->renderTextDiff(
                                                $titleFieldDiffs['detail'] ?? null,
                                                true,
                                                $titleIsNewRow
                                            ); ?>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } ?>

                            <?php $groupChanges = $entry['groups'] ?? []; ?>
                            <?php if ($groupChanges !== []) { ?>
                                <div class="mb-3">
                                    <h2 class="h5">Trophy Groups</h2>
                                    <div class="table-responsive">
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
                                                <?php foreach ($groupChanges as $groupChange) { ?>
                                                    <?php
                                                    $groupChangedFields = $groupChange['changedFields'] ?? [
                                                        'name' => false,
                                                        'detail' => false,
                                                        'icon_url' => false
                                                    ];
                                                    $groupFieldDiffs = $groupChange['fieldDiffs'] ?? [];
                                                    $groupIsNewRow = $groupChange['isNewRow'] ?? false;
                                                    ?>
                                                    <tr class="<?= $groupIsNewRow ? 'table-success' : ''; ?>">
                                                        <td>
                                                            <span class="badge
                                                                text-bg-secondary"><?=
                                                                    Html::escape($groupChange['group_id']);
                                                                ?></span>
                                                        </td>
                                                        <td>
                                                            <?php if ($groupIsNewRow) { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $groupChange['name'] ?? null
                                                                ); ?>
                                                            <?php } elseif ($groupChangedFields['name'] ?? false) { ?>
                                                                <?= $historyRenderer->renderTextDiff(
                                                                    $groupFieldDiffs['name'] ?? null
                                                                ); ?>
                                                            <?php } else { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $groupChange['name'] ?? null
                                                                ); ?>
                                                            <?php } ?>
                                                        </td>
                                                        <td>
                                                            <?php if ($groupIsNewRow) { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $groupChange['detail'] ?? null,
                                                                    true
                                                                ); ?>
                                                            <?php } elseif ($groupChangedFields['detail'] ?? false) { ?>
                                                                <?= $historyRenderer->renderTextDiff(
                                                                    $groupFieldDiffs['detail'] ?? null,
                                                                    true
                                                                ); ?>
                                                            <?php } else { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $groupChange['detail'] ?? null,
                                                                    true
                                                                ); ?>
                                                            <?php } ?>
                                                        </td>
                                                        <td class="text-center">
                                                            <?php if ($groupIsNewRow) { ?>
                                                                <?= $historyRenderer->renderSingleIcon(
                                                                    $groupChange['icon_url'] ?? null,
                                                                    $game,
                                                                    HistoryIconType::Group,
                                                                    $groupChange['name'] ?? ''
                                                                ); ?>
                                                            <?php } elseif (
                                                                $groupChangedFields['icon_url'] ?? false
) { ?>
                                                                <?= $historyRenderer->renderIconDiff(
                                                                    $groupFieldDiffs['icon_url'] ?? null,
                                                                    $game,
                                                                    HistoryIconType::Group,
                                                                    $groupChange['name'] ?? ''
                                                                ); ?>
                                                            <?php } else { ?>
                                                                <?= $historyRenderer->renderSingleIcon(
                                                                    $groupChange['icon_url'] ?? null,
                                                                    $game,
                                                                    HistoryIconType::Group,
                                                                    $groupChange['name'] ?? ''
                                                                ); ?>
                                                            <?php } ?>
                                                        </td>
                                                    </tr>
                                                <?php } ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php } ?>

                            <?php $trophyChanges = $entry['trophies'] ?? []; ?>
                            <?php if ($trophyChanges !== []) { ?>
                                <div>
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
                                                <?php foreach ($trophyChanges as $trophyChange) { ?>
                                                    <?php
                                                    $trophyChangedFields = $trophyChange['changedFields'] ?? [
                                                        'name' => false,
                                                        'detail' => false,
                                                        'icon_url' => false,
                                                        'progress_target_value' => false
                                                    ];
                                                    $trophyFieldDiffs = $trophyChange['fieldDiffs'] ?? [];
                                                    $trophyIsNewRow = $trophyChange['isNewRow'] ?? false;
                                                    ?>
                                                    <tr class="<?= $trophyIsNewRow ? 'table-success' : ''; ?>">
                                                        <td class="<?=
                                                            ($trophyChange['isNewRow'] ?? false) ? 'table-success' : '';
                                                        ?>">
                                                            <span class="badge
                                                                text-bg-secondary"><?=
                                                                    Html::escape($trophyChange['group_id']);
                                                                ?></span>
                                                        </td>
                                                        <td class="<?=
                                                            ($trophyChange['isNewRow'] ?? false) ? 'table-success' : '';
                                                        ?>">
                                                            <?php if ($trophyChange['is_unobtainable'] ?? false) { ?>
                                                                <span class="badge text-bg-warning"
                                                                    title="<?=
                                                                    'This trophy is unobtainable and not accounted for '
                                                                    . 'on any leaderboard.'
                                                                    ?>"><?= (int) $trophyChange['order_id']; ?></span>
                                                            <?php } else { ?>
                                                                <?= (int) $trophyChange['order_id']; ?>
                                                            <?php } ?>
                                                        </td>
                                                        <td class="<?=
                                                            (
                                                                ($trophyChange['isNewRow'] ?? false)
                                                                || ($trophyChangedFields['name'] ?? false)
                                                                   ) ? 'table-success' : '';
                                                                    ?>">
                                                            <?php if ($trophyIsNewRow) { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $trophyChange['name'] ?? null
                                                                ); ?>
                                                            <?php } elseif ($trophyChangedFields['name'] ?? false) { ?>
                                                                <?= $historyRenderer->renderTextDiff(
                                                                    $trophyFieldDiffs['name'] ?? null
                                                                ); ?>
                                                            <?php } else { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $trophyChange['name'] ?? null
                                                                ); ?>
                                                            <?php } ?>
                                                        </td>
                                                        <td class="<?=
                                                            (
                                                                ($trophyChange['isNewRow'] ?? false)
                                                                || ($trophyChangedFields['detail'] ?? false)
                                                                   ) ? 'table-success' : '';
                                                                    ?>">
                                                            <?php if ($trophyIsNewRow) { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $trophyChange['detail'] ?? null,
                                                                    true
                                                                ); ?>
                                                            <?php } elseif (
                                                                $trophyChangedFields['detail'] ?? false
) { ?>
                                                                <?= $historyRenderer->renderTextDiff(
                                                                    $trophyFieldDiffs['detail'] ?? null,
                                                                    true
                                                                ); ?>
                                                            <?php } else { ?>
                                                                <?= $historyRenderer->renderSingleText(
                                                                    $trophyChange['detail'] ?? null,
                                                                    true
                                                                ); ?>
                                                            <?php } ?>
                                                        </td>
                                                        <td class="<?=
                                                            (
                                                                ($trophyChange['isNewRow'] ?? false)
                                                                || (
                                                                    $trophyChangedFields['progress_target_value']
                                                                        ?? false
                                                                )
                                                                   ) ? 'table-success' : '';
                                                                    ?>">
                                                            <?php if ($trophyIsNewRow) { ?>
                                                                <?= $historyRenderer->renderSingleNumber(
                                                                    $trophyChange['progress_target_value'] ?? null
                                                                ); ?>
                                                            <?php } elseif (
                                                                $trophyChangedFields['progress_target_value'] ?? false
) { ?>
                                                                <?= $historyRenderer->renderNumberDiff(
                                                                    $trophyFieldDiffs['progress_target_value'] ?? null
                                                                ); ?>
                                                            <?php } else { ?>
                                                                <?= $historyRenderer->renderSingleNumber(
                                                                    $trophyChange['progress_target_value'] ?? null
                                                                ); ?>
                                                            <?php } ?>
                                                        </td>
                                                        <td class="text-center">
                                                            <?php if ($trophyIsNewRow) { ?>
                                                                <?= $historyRenderer->renderSingleIcon(
                                                                    $trophyChange['icon_url'] ?? null,
                                                                    $game,
                                                                    HistoryIconType::Trophy,
                                                                    $trophyChange['name'] ?? ''
                                                                ); ?>
                                                            <?php } elseif (
                                                                $trophyChangedFields['icon_url'] ?? false
) { ?>
                                                                <?= $historyRenderer->renderIconDiff(
                                                                    $trophyFieldDiffs['icon_url'] ?? null,
                                                                    $game,
                                                                    HistoryIconType::Trophy,
                                                                    $trophyChange['name'] ?? ''
                                                                ); ?>
                                                            <?php } else { ?>
                                                                <?= $historyRenderer->renderSingleIcon(
                                                                    $trophyChange['icon_url'] ?? null,
                                                                    $game,
                                                                    HistoryIconType::Trophy,
                                                                    $trophyChange['name'] ?? ''
                                                                ); ?>
                                                            <?php } ?>
                                                        </td>
                                                    </tr>
                                                <?php } ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
</main>

<?php require_once 'footer.php'; ?>
