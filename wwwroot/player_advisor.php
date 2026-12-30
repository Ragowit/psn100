<?php

declare(strict_types=1);

use PSN100\ListControlsRenderer;
use PSN100\PaginationRenderer;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerAdvisorService;
use PSN100\PlayerNotices;
use PSN100\PlayerPage;
use PSN100\PlayerSummaryService;
use PSN100\RarityScale;
use PSN100\RequestParameter;

/**
 * The trophies that a player hasn't earned in the played games, from the most common one.
 *
 * @var PDO $database
 * @var PaginationRenderer $paginationRenderer
 * @var Player $player
 * @var PlayerPage $playerPage
 */

$platforms = PlatformFilter::fromQuery($_GET);
$rarityScale = RequestParameter::toSort(RarityScale::class, $_GET['sort'] ?? null) ?? RarityScale::Rarity;
$playerAdvisorService = new PlayerAdvisorService($database);
$paginator = $playerAdvisorService->createPaginator(
    $player,
    $platforms,
    RequestParameter::toPage($_GET['page'] ?? null)
);
$playerSummary = new PlayerSummaryService($database)->getSummary($player);
$listControls = new ListControlsRenderer();

// What the table of trophies shows.
$trophies = $playerAdvisorService->getTrophies($player, $platforms, $rarityScale, $paginator);
$rarityScales = [$rarityScale];
$playerOnlineId = $player->onlineId;
$notice = PlayerNotices::getRestriction($player);

$title = "{$player->onlineId}'s Trophy Advisor ~ PSN 100%";
require_once("header.php");
?>

<main class="container">
    <?php require_once("player_header.php"); ?>

    <div class="p-3">
        <div class="row">
            <?php require __DIR__ . '/player_menu.php'; ?>

            <div class="col-12 col-lg-3 mb-3">
                <form>
                    <div class="input-group d-flex justify-content-end">
                        <?= $listControls->renderFilterMenu($platforms->getCheckboxes()); ?>
                        <?= $listControls->renderSortBox(
                            [RarityScale::Difficulty, RarityScale::Rarity],
                            $rarityScale
                        ); ?>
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
        $paginator,
        $platforms->getQuery() + ($rarityScale === RarityScale::Rarity ? [] : ['sort' => $rarityScale->value]),
        'Trophy advisor navigation'
    ); ?>
</main>

<?php
require_once("footer.php");
?>
