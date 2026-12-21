<?php

declare(strict_types=1);

use PSN100\GameCardImageLoading;
use PSN100\GameListFilter;
use PSN100\GameListItem;
use PSN100\GameListPage;
use PSN100\GameListService;
use PSN100\GameListSort;
use PSN100\Html;
use PSN100\Igdb\IgdbFilterFormBuilder;
use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbGameListFilter;
use PSN100\PlayerPlatformFilterOptions;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PsnOnlineIdValidator;
use PSN100\SearchQueryHelper;
use PSN100\StaticAsset;

$title = "Games ~ PSN 100%";

$filter = GameListFilter::fromArray($_GET ?? []);
$searchQueryHelper = new SearchQueryHelper();
$gameListService = new GameListService($database, $searchQueryHelper);
$gameListPage = new GameListPage($gameListService, $filter);

$filter = $gameListPage->getFilter();
$games = $gameListPage->getGames();
$playerName = $gameListPage->getPlayerName();
$totalGames = $gameListPage->getTotalGames();
$startIndex = $gameListPage->getRangeStart();
$endIndex = $gameListPage->getRangeEnd();
$platformFilterOptions = PlayerPlatformFilterOptions::fromSelectionCallback(
    $filter->isPlatformSelected(...)
);
$platformFilterRenderer = PlayerPlatformFilterRenderer::createDefault();
$igdbFilter = $filter->getIgdbFilter();
$igdbFilterDescriptions = $igdbFilter->isEmpty() ? [] : $gameListService->describeIgdbFilter($igdbFilter);
$igdbClearParameters = $filter->getQueryParametersForPagination();
foreach (IgdbGameListFilter::parameterNames() as $igdbParameterName) {
    unset($igdbClearParameters[$igdbParameterName]);
}
$igdbFilterGroups = new IgdbFilterFormBuilder(new IgdbFilterOptionRepository($database))->build($igdbFilter);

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
                    <input type="hidden" name="page" value="<?= $gameListPage->getCurrentPage(); ?>">
                    <input type="hidden" name="search" value="<?= Html::escape($filter->getSearch()); ?>">
                    <?php
                    // The IGDB filter checkboxes further down belong to this form (form="game-list-form").
                    ?>
                    <input type="text" name="player" class="form-control rounded-start" minlength="3" maxlength="16"
                        pattern="<?= Html::escape(PsnOnlineIdValidator::HTML_PATTERN); ?>"
                        placeholder="View as player..." value="<?= Html::escape($filter->getPlayer() ?? ''); ?>"
                        aria-label="Text input to show completed games for specified player">

                    <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                        aria-expanded="false">Filter</button>
                    <ul class="dropdown-menu p-2">
                        <?= $platformFilterRenderer->renderOptionItems($platformFilterOptions); ?>
                        <?php
                        if ($filter->shouldShowUncompletedOption()) {
                            ?>
                            <li>
                                <div class="form-check">
                                    <input class="form-check-input"
                                        type="checkbox"<?= ($filter->shouldFilterUncompleted() ? ' checked' : ''); ?>
                                        value="true" data-auto-submit id="filterCompletedGames"
                                        name="filter">
                                    <label class="form-check-label" for="filterCompletedGames">
                                        Uncompleted Games
                                    </label>
                                </div>
                            </li>
                            <?php
                        }
                        ?>
                    </ul>

                    <select class="form-select" name="sort" aria-label="Sort by" data-auto-submit>
                        <option disabled>Sort by...</option>
                        <option value="<?= GameListSort::Added->value; ?>"<?=
                            ($filter->isSort(GameListSort::Added) ? ' selected' : '');
                        ?>>Added
                            to Site</option>
                        <?php
                        if ($filter->hasSearch() || $filter->isSort(GameListSort::Search)) {
                            ?>
                            <option value="<?= GameListSort::Search->value; ?>"<?=
                                ($filter->isSort(GameListSort::Search) ? ' selected' : '');
                            ?>>Best
                                Match</option>
                            <?php
                        }
                        ?>
                        <option value="<?= GameListSort::Completion->value; ?>"<?=
                            ($filter->isSort(GameListSort::Completion) ? ' selected' : '');
                        ?>>Completion
                            Rate</option>
                        <option value="<?= GameListSort::Name->value; ?>"<?=
                            ($filter->isSort(GameListSort::Name) ? ' selected' : '');
                        ?>>Name</option>
                        <option value="<?= GameListSort::Owners->value; ?>"<?=
                            ($filter->isSort(GameListSort::Owners) ? ' selected' : '');
                        ?>>Owners</option>
                        <option value="<?= GameListSort::Difficulty->value; ?>"<?=
                            ($filter->isSort(GameListSort::Difficulty) ? ' selected' : '');
                        ?>>Points (Difficulty)</option>
                        <option value="<?= GameListSort::Rarity->value; ?>"<?=
                            ($filter->isSort(GameListSort::Rarity) ? ' selected' : '');
                        ?>>Points (Rarity)</option>
                        <option value="<?= GameListSort::ReleaseNewest->value; ?>"<?=
                            ($filter->isSort(GameListSort::ReleaseNewest) ? ' selected' : '');
                        ?>>Release (Newest)</option>
                        <option value="<?= GameListSort::ReleaseOldest->value; ?>"<?=
                            ($filter->isSort(GameListSort::ReleaseOldest) ? ' selected' : '');
                        ?>>Release (Oldest)</option>
                    </select>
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
                                href="/game?<?= Html::escape(http_build_query($igdbClearParameters)); ?>">Clear</a>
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
        /** @var GameListItem $game */
        foreach ($games as $gameIndex => $game) {
            $gameLink = $game->getRelativeUrl($utility, $playerName);
            $cardClass = $game->getCardBackgroundClass();
            $iconPath = $game->getIconPath();
            $platforms = $game->getPlatforms();
            $owners = $game->getOwners();
            $rarityPoints = $game->getRarityPoints();
            $inGameRarityPoints = $game->getInGameRarityPoints();
            $difficulty = $game->getDifficulty();
            $statusBadge = $game->getStatusBadge();
            ?>
            <div class="col-md-6 col-xl-3">
                <div class="<?= $cardClass; ?> p-3 rounded mb-3 text-center vstack gap-1">
                    <div class="vstack gap-1">
                        <!-- image, platforms and status -->
                        <div>
                            <div class="card">
                                <div class="d-flex justify-content-center align-items-center"
                                    style="min-height: 11.5rem;">
                                    <a href="/game/<?= $gameLink; ?>">
                                        <img <?= GameCardImageLoading::forIndex($gameIndex)->value; ?>
                                            class="card-img object-fit-scale" style="height: 11.5rem;"
                                            src="/img/title/<?= Html::escape($iconPath); ?>"
                                            alt="<?= Html::escape($game->getName()); ?>">
                                        <div class="card-img-overlay d-flex align-items-end p-2">
                                            <?php
                                            foreach ($platforms as $platform) {
                                                echo "<span class=\"badge rounded-pill text-bg-primary p-2 me-1\">"
                                                    . Html::escape($platform) . "</span> ";
                                            }
                                            ?>
                                        </div>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- owners & cr -->
                        <div>
                            <?= number_format($owners); ?> <?= $game->getOwnersLabel(); ?> (<?= $difficulty; ?>%)
                        </div>

                        <!-- name -->
                        <div class="text-center">
                            <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                                href="/game/<?= $gameLink; ?>">
                                <?= Html::escape($game->getName()); ?>
                            </a>
                        </div>

                        <div>
                            <hr class="m-0">
                        </div>

                        <!-- trophies -->
                        <div>
                            <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                                <span class="trophy-platinum"><?= $game->getPlatinum(); ?></span> &bull;
                                <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                                <span class="trophy-gold"><?= $game->getGold(); ?></span> &bull;
                                <img src="/img/trophy-silver.svg" alt="Silver" height="18">
                                <span class="trophy-silver"><?= $game->getSilver(); ?></span> &bull;
                                <img src="/img/trophy-bronze.svg" alt="Bronze" height="18">
                                <span class="trophy-bronze"><?= $game->getBronze(); ?></span>
                        </div>

                        <!-- rarity points / status -->
                        <div>
                            <?php
                            if ($filter->isReleaseSort()) {
                                $releaseDate = $game->getFirstReleaseDate();
                                echo $releaseDate === null
                                    ? 'Release date unknown'
                                    : 'Released <time datetime="' . $releaseDate . '">' . $releaseDate . '</time>';
                                echo ' ';
                            } elseif ($game->shouldShowRarityPoints() && $filter->isSort(GameListSort::Rarity)) {
                                echo number_format($rarityPoints) . ' Rarity Points';
                            } elseif ($game->shouldShowRarityPoints() && $filter->isSort(GameListSort::Difficulty)) {
                                echo number_format($inGameRarityPoints) . ' Difficulty Points';
                            } elseif ($statusBadge !== null) {
                                ?>
                                <span class="<?= $statusBadge->getCssClass(); ?>"
                                    title="<?= $statusBadge->getTooltip(); ?>"><?= $statusBadge->getLabel(); ?></span>
                                <?php
                            }

                            if ($game->isCompleted()) {
                                ?>
                                <span class="badge rounded-pill text-bg-success"
                                    title="Player have completed this game to 100%!">Completed!</span>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }
        ?>
    </div>

    <div class="row">
        <div class="col-12">
            <p class="text-center">
                <?= $startIndex; ?>-<?= $endIndex; ?> of <?= number_format($totalGames); ?>
            </p>
        </div>
        <div class="col-12">
            <?= $paginationRenderer->render(
                $gameListPage->getCurrentPage(),
                $gameListPage->getLastPage(),
                static fn (int $pageNumber): array => $gameListPage->getPageQueryParameters($pageNumber),
                'Games page navigation'
            ); ?>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
