<?php

declare(strict_types=1);

use PSN100\GameListFilter;
use PSN100\GameListService;
use PSN100\GameListSort;
use PSN100\Html;
use PSN100\Igdb\IgdbFilterFormBuilder;
use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbGameListFilter;
use PSN100\ListControlsRenderer;
use PSN100\PaginationRenderer;
use PSN100\PsnOnlineIdValidator;
use PSN100\RequestParameter;
use PSN100\SearchQueryHelper;
use PSN100\StaticAsset;

/**
 * The list of games.
 *
 * @var PDO $database
 * @var PaginationRenderer $paginationRenderer
 */

$gameListService = new GameListService($database, new SearchQueryHelper());
$filter = GameListFilter::fromQuery($_GET);
$filter = $filter->withPlayer($gameListService->resolvePlayer($filter->player));
$paginator = $gameListService->createPaginator($filter, RequestParameter::toPage($_GET['page'] ?? null));
$games = $gameListService->getGames($filter, $paginator);
$listControls = new ListControlsRenderer();
$igdbFilterDescriptions = $gameListService->describeIgdbFilter($filter->igdb);
$igdbFilterGroups = new IgdbFilterFormBuilder(new IgdbFilterOptionRepository($database))->build($filter->igdb);

$title = "Games ~ PSN 100%";
require_once("header.php");
?>

<main class="container">
    <div class="row">
        <div class="col-4 col-lg-8">
            <h1>Games</h1>
        </div>

        <div class="col-8 col-lg-4">
            <form id="game-list-form">
                <div class="input-group d-flex justify-content-end">
                    <input type="hidden" name="page" value="<?= $paginator->getCurrentPage(); ?>">
                    <input type="hidden" name="search" value="<?= Html::escape($filter->search); ?>">
                    <?php
                    // The IGDB filter checkboxes further down belong to this form (form="game-list-form").
                    ?>
                    <input type="text" name="player" class="form-control rounded-start" minlength="3" maxlength="16"
                        pattern="<?= Html::escape(PsnOnlineIdValidator::HTML_PATTERN); ?>"
                        placeholder="View as player..." value="<?= Html::escape($filter->player ?? ''); ?>"
                        aria-label="Text input to show completed games for specified player">

                    <?= $listControls->renderFilterMenu($filter->getCheckboxes()); ?>
                    <?= $listControls->renderSortBox($filter->getSorts(), $filter->sort); ?>
                </div>
            </form>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <?php
            // Without an active filter only the toggle button shows; the panel itself starts collapsed.
            $igdbFilterActive = $igdbFilterDescriptions !== [];
            ?>
            <div class="<?= $igdbFilterActive ? 'bg-body-tertiary p-3 rounded mb-3' : 'mb-3'; ?>">
                <div class="d-flex flex-wrap align-items-start gap-2 <?=
                    $igdbFilterActive ? 'justify-content-between' : 'justify-content-end'; ?>">
                    <div>
                        <?php
                        foreach ($igdbFilterDescriptions as $igdbFilterDescription) {
                            ?>
                            <div>
                                <strong><?= Html::escape($igdbFilterDescription['label']); ?>:</strong>
                                <?= implode(', ', array_map(Html::escape(...), $igdbFilterDescription['names'])); ?>
                                <?= $igdbFilterDescription['exact']
                                    ? '<span class="badge text-bg-secondary">exact</span>'
                                    : ''; ?>
                            </div>
                            <?php
                        }
                        ?>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                            data-bs-target="#igdb-filter-panel" aria-expanded="false"
                            aria-controls="igdb-filter-panel"><?= $igdbFilterActive
                                ? 'Edit filter'
                                : 'Filter by genre, developer &amp; more'; ?></button>
                        <?php
                        if ($igdbFilterActive) {
                            ?>
                            <a class="btn btn-link btn-sm"
                                href="/game?<?=
                                    Html::escape(http_build_query($filter->getQueryWithoutIgdb()));
                                ?>">Clear</a>
                            <?php
                        }
                        ?>
                    </div>
                </div>

                <div class="collapse" id="igdb-filter-panel">
                    <div class="<?= $igdbFilterActive ? 'mt-3' : 'bg-body-tertiary p-3 rounded mt-2'; ?>">
                    <div class="row g-3 mt-0">
                        <?php
                        foreach ($igdbFilterGroups as $igdbFilterGroup) {
                            $igdbKey = Html::escape($igdbFilterGroup->relation->queryKey());
                            $igdbLabel = Html::escape($igdbFilterGroup->label());
                            $igdbField = Html::escape($igdbFilterGroup->fieldName());
                            ?>
                            <div class="col-md-6 col-xl-3">
                                <fieldset>
                                    <legend class="fs-6 fw-bold mb-1"><?= $igdbLabel; ?></legend>
                                    <?php
                                    if ($igdbFilterGroup->isSearchable()) {
                                        ?>
                                        <input type="search" class="form-control form-control-sm mb-1"
                                            autocomplete="off"
                                            minlength="2" maxlength="100"
                                            placeholder="Search <?= strtolower($igdbLabel); ?>..."
                                            aria-label="Search <?= strtolower($igdbLabel); ?>"
                                            data-igdb-search="<?= $igdbKey; ?>">
                                        <div class="list-group list-group-flush small mb-1"
                                            data-igdb-results="<?= $igdbKey; ?>" aria-live="polite"></div>
                                        <?php
                                    }
                                    ?>
                                    <div class="overflow-auto" style="max-height: 12rem;"
                                        data-igdb-options="<?= $igdbKey; ?>"
                                        data-igdb-field="<?= $igdbField; ?>">
                                        <?php
                                        foreach ($igdbFilterGroup->options as $igdbOption) {
                                            $igdbOptionId = 'igdb-' . $igdbKey . '-' . $igdbOption->id;
                                            $igdbChecked = $igdbFilterGroup->isSelected($igdbOption) ? ' checked' : '';
                                            ?>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" form="game-list-form"
                                                    name="<?= $igdbField; ?>" value="<?= $igdbOption->id; ?>"
                                                    id="<?= $igdbOptionId; ?>"<?= $igdbChecked; ?>>
                                                <label class="form-check-label" for="<?= $igdbOptionId; ?>">
                                                    <?= Html::escape($igdbOption->name); ?>
                                                    <span class="text-body-secondary">(<?=
                                                        number_format($igdbOption->titleCount); ?>)</span>
                                                </label>
                                            </div>
                                            <?php
                                        }

                                        if ($igdbFilterGroup->options === [] && !$igdbFilterGroup->isSearchable()) {
                                            ?>
                                            <p class="text-body-secondary small mb-0">No games with this data yet.</p>
                                            <?php
                                        }
                                        ?>
                                    </div>
                                    <div class="form-check form-switch mt-1">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                            form="game-list-form" name="<?= IgdbGameListFilter::EXACT_PARAMETER; ?>[]"
                                            value="<?= $igdbKey; ?>" id="igdb-exact-<?= $igdbKey; ?>"<?=
                                                $igdbFilterGroup->exact ? ' checked' : ''; ?>>
                                        <label class="form-check-label small" for="igdb-exact-<?= $igdbKey; ?>">
                                            Exactly these, nothing more
                                        </label>
                                    </div>
                                </fieldset>
                            </div>
                            <?php
                        }
                        ?>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <button type="submit" class="btn btn-primary btn-sm" form="game-list-form" name="page"
                            value="1">Apply filter</button>
                        <small class="text-body-secondary">Games must have every checked value. The numbers count
                            games with the value.</small>
                    </div>
                    <?php
                    if (!$igdbFilterActive) {
                        ?>
                        <small class="d-block mt-2">Data from <a href="https://www.igdb.com/" target="_blank"
                            rel="noopener noreferrer">IGDB</a></small>
                        <?php
                    }
                    ?>
                    </div>
                </div>
                <?php
                if ($igdbFilterActive) {
                    ?>
                    <small class="d-block mt-2">Data from <a href="https://www.igdb.com/" target="_blank"
                        rel="noopener noreferrer">IGDB</a></small>
                    <?php
                }
                ?>
            </div>
        </div>
    </div>
    <script src="<?= Html::escape(StaticAsset::url('/js/igdb-game-filter.js')); ?>" defer></script>

    <div class="row">
        <?php
        $playerOnlineId = $filter->player;

        foreach ($games as $index => $item) {
            $cardClass = match (true) {
                $item->isCompleted => 'bg-success-subtle',
                $item->game->status->isUnavailable() => 'bg-warning-subtle',
                default => 'bg-body-tertiary',
            };
            ?>
            <div class="col-md-6 col-xl-3">
                <div class="<?= $cardClass; ?> p-3 rounded mb-3 text-center vstack gap-1">
                    <?php require __DIR__ . '/game_card.php'; ?>

                    <!-- release date / points / status -->
                    <div>
                        <?php
                        if ($filter->sort->isByRelease()) {
                            echo $item->firstReleaseDate === null
                                ? 'Release date unknown'
                                : sprintf('Released <time datetime="%1$s">%1$s</time>', $item->firstReleaseDate);
                        } elseif (!$item->game->isCounted()) {
                            echo $item->game->renderStatus();
                        } elseif ($filter->sort === GameListSort::Rarity) {
                            echo number_format($item->rarityPoints) . ' Rarity Points';
                        } elseif ($filter->sort === GameListSort::Difficulty) {
                            echo number_format($item->inGameRarityPoints) . ' Difficulty Points';
                        }

                        if ($item->isCompleted) {
                            ?>
                            <span class="badge rounded-pill text-bg-success"
                                title="Player has completed this game to 100%!">Completed!</span>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </div>
            <?php
        }
        ?>
    </div>

    <?= $paginationRenderer->renderListFooter($paginator, $filter->getQuery(), 'Games page navigation'); ?>
</main>

<?php
require_once("footer.php");
?>
