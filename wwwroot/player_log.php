<?php

declare(strict_types=1);

use PSN100\ListControlsRenderer;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerLogService;
use PSN100\PlayerLogSort;
use PSN100\PlayerNotices;
use PSN100\PlayerPage;
use PSN100\PlayerSummaryService;
use PSN100\RarityScale;
use PSN100\RequestParameter;

/**
 * The trophies that a player has earned.
 *
 * @var PDO $database
 * @var Player $player
 * @var PlayerPage $playerPage
 */

$platforms = PlatformFilter::fromQuery($_GET);
$sort = RequestParameter::toSort(PlayerLogSort::class, $_GET['sort'] ?? null) ?? PlayerLogSort::Date;
$playerLogService = new PlayerLogService($database);
$totalTrophies = $playerLogService->countTrophies($player, $platforms);
$playerSummary = new PlayerSummaryService($database)->getSummary($player);
$listControls = new ListControlsRenderer();

// What the table of trophies shows.
$trophies = $playerLogService->getTrophies($player, $platforms, $sort);
$rarityScales = RarityScale::cases();
$playerOnlineId = $player->onlineId;
$notice = PlayerNotices::getRestriction($player);

$title = "{$player->onlineId}'s Trophy Log ~ PSN 100%";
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
                        <?= $listControls->renderSortBox(PlayerLogSort::cases(), $sort); ?>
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
                Showing <?= count($trophies); ?> of <?= number_format($totalTrophies); ?> trophies (up to
                <?= PlayerLogService::LIMIT; ?> based on your sort and filters).
            </p>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
