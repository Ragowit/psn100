<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\PlayerAdvisorPageContext;
use PSN100\PlayerAdvisorSort;
use PSN100\PlayerPageAccessGuard;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PlayerRouteView;
use PSN100\RarityScale;

$playerPageAccessGuard = PlayerPageAccessGuard::fromAccountId($accountId ?? null);
$accountId = $playerPageAccessGuard->requireAccountId();

$playerAdvisorPageContext = PlayerAdvisorPageContext::fromGlobals(
    $database,
    $player,
    (int) $accountId,
    $_GET ?? []
);

$playerAdvisorPage = $playerAdvisorPageContext->getPlayerAdvisorPage();
$playerSummary = $playerAdvisorPageContext->getPlayerSummary();
$playerAdvisorFilter = $playerAdvisorPageContext->getFilter();
$trophies = $playerAdvisorPage->getAdvisableTrophies();
$playerNavigation = $playerAdvisorPageContext->getPlayerNavigation();
$platformFilterOptions = $playerAdvisorPageContext->getPlatformFilterOptions();
$platformFilterRenderer = PlayerPlatformFilterRenderer::createDefault();
$playerStatusNotice = $playerAdvisorPageContext->getPlayerStatusNotice();
$playerOnlineId = $playerAdvisorPageContext->getPlayerOnlineId();
$rarityScales = [
    $playerAdvisorFilter->isSort(PlayerAdvisorSort::Difficulty) ? RarityScale::Difficulty : RarityScale::Rarity,
];

$title = $playerAdvisorPageContext->getTitle();
require_once("header.php");
?>

<main class="container">
    <?php
    require_once("player_header.php");
    ?>

    <div class="p-3">
        <div class="row">
            <div class="col-12 col-lg-3">
                <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover text-danger"
                    href="<?= Html::escape(PlayerRouteView::Report->getPath($playerOnlineId)); ?>">Report Player</a>
            </div>

            <div class="col-12 col-lg-6 mb-3 text-center">
                <?php require __DIR__ . '/player_navigation.php'; ?>
            </div>

            <div class="col-12 col-lg-3 mb-3">
                <form>
                    <div class="input-group d-flex justify-content-end">
                        <?= $platformFilterRenderer->renderDropdownControls($platformFilterOptions); ?>

                        <select class="form-select" name="sort" aria-label="Sort by" data-auto-submit>
                            <option disabled>Sort by...</option>
                            <option value="<?=
                                PlayerAdvisorSort::Difficulty->value;
                            ?>"<?php if ($playerAdvisorFilter->isSort(PlayerAdvisorSort::Difficulty)) {
                                echo ' selected';
                            } ?>>Difficulty</option>
                            <option value="<?=
                                PlayerAdvisorSort::Rarity->value;
                            ?>"<?php if ($playerAdvisorFilter->isSort(PlayerAdvisorSort::Rarity)) {
                                echo ' selected';
                            } ?>>Rarity</option>
                        </select>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12 mb-3">
            <div class="bg-body-tertiary p-3 rounded">
                <?php require __DIR__ . '/trophy_table.php'; ?>
            </div>
        </div>
    </div>

    <?= $paginationRenderer->renderListFooter(
        $playerAdvisorPage->getPaginator(),
        $playerAdvisorFilter->getFilterParameters(),
        'Trophy advisor navigation'
    ); ?>
</main>

<?php
require_once("footer.php");
?>
