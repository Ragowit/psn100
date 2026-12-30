<?php

declare(strict_types=1);

use PSN100\ListControlsRenderer;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerNotices;
use PSN100\PlayerPage;
use PSN100\PlayerRandomGamesService;
use PSN100\PlayerSummaryService;

/**
 * Some games that a player hasn't completed, new ones each time.
 *
 * @var PDO $database
 * @var Player $player
 * @var PlayerPage $playerPage
 */

$platforms = PlatformFilter::fromQuery($_GET);
$randomGames = new PlayerRandomGamesService($database)->getRandomGames($player, $platforms);
$playerSummary = new PlayerSummaryService($database)->getSummary($player);
$playerOnlineId = $player->onlineId;
$restriction = PlayerNotices::getRestriction($player);

$title = "{$player->onlineId}'s Random Games ~ PSN 100%";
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
                        <?= new ListControlsRenderer()->renderFilterMenu($platforms->getCheckboxes()); ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row">
        <?php if ($restriction !== null) { ?>
            <div class="col-12 text-center">
                <h3><?= $restriction; ?></h3>
            </div>
        <?php } ?>

        <?php foreach ($randomGames as $index => $item) { ?>
            <div class="col-md-6 col-xl-3">
                <div class="bg-body-tertiary p-3 rounded mb-3 text-center vstack gap-1">
                    <?php require __DIR__ . '/game_card.php'; ?>

                    <div><?= number_format($item->rarityPoints); ?> Rarity Points</div>
                    <div><?= number_format($item->inGameRarityPoints); ?> Difficulty Points</div>
                </div>
            </div>
        <?php } ?>
    </div>
</main>

<?php
require_once("footer.php");
?>
