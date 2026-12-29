<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\PlayerLogPageContext;
use PSN100\PlayerLogService;
use PSN100\PlayerLogSort;
use PSN100\PlayerPageAccessGuard;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PlayerRouteView;
use PSN100\PlayerStatusNotice;
use PSN100\RarityScale;

$playerPageAccessGuard = PlayerPageAccessGuard::fromAccountId($accountId ?? null);
$accountId = $playerPageAccessGuard->requireAccountId();

$pageContext = PlayerLogPageContext::fromGlobals(
    $database,
    $player,
    (int) $accountId,
    $_GET ?? []
);

$playerSummary = $pageContext->getPlayerSummary();
$playerLogPage = $pageContext->getPlayerLogPage();
$playerLogFilter = $pageContext->getFilter();
$trophies = $pageContext->getTrophies();
$rarityScales = RarityScale::cases();
$playerNavigation = $pageContext->getPlayerNavigation();
$platformFilterOptions = $pageContext->getPlatformFilterOptions();
$platformFilterRenderer = PlayerPlatformFilterRenderer::createDefault();

$playerOnlineId = $pageContext->getPlayerOnlineId();
$playerAccountId = $pageContext->getPlayerAccountId();
$playerStatusNotice = null;

if ($pageContext->isPlayerFlagged()) {
    $playerStatusNotice = PlayerStatusNotice::flagged($playerOnlineId, (string) $playerAccountId);
} elseif ($pageContext->isPlayerPrivate()) {
    $playerStatusNotice = PlayerStatusNotice::privateProfile();
}

$title = $pageContext->getTitle();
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
                    href="<?= Html::escape(PlayerRouteView::Report->getPath($player['online_id'])); ?>">Report
                    Player</a>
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
                            <option value="<?= PlayerLogSort::Date->value; ?>"<?=
                                $playerLogFilter->isSort(PlayerLogSort::Date) ? ' selected' : '';
                            ?>>Date</option>
                            <option value="<?= PlayerLogSort::Difficulty->value; ?>"<?=
                                $playerLogFilter->isSort(PlayerLogSort::Difficulty) ? ' selected' : '';
                            ?>>Difficulty</option>
                            <option value="<?= PlayerLogSort::Rarity->value; ?>"<?=
                                $playerLogFilter->isSort(PlayerLogSort::Rarity) ? ' selected' : '';
                            ?>>Rarity</option>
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

    <div class="row">
        <div class="col-12">
            <p class="text-center">
                Showing <?= number_format(count($trophies)); ?> of
                    <?= number_format($playerLogPage->getTotalTrophies()); ?> trophies (up to
                    <?= number_format(PlayerLogService::PAGE_SIZE); ?> based on your sort and filters).
            </p>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
