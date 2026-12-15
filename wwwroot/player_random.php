<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\PlayerPageAccessGuard;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PlayerRandomGamesPageContext;
use PSN100\PlayerStatusNotice;
use PSN100\PlayerUrlBuilder;

$playerPageAccessGuard = PlayerPageAccessGuard::fromAccountId($accountId ?? null);
$accountId = $playerPageAccessGuard->requireAccountId();

$context = PlayerRandomGamesPageContext::fromGlobals(
    $database,
    $utility,
    $player,
    (int) $accountId,
    $_GET ?? []
);

$playerRandomGamesFilter = $context->getFilter();
$playerSummary = $context->getPlayerSummary();
$randomGames = $context->getRandomGames();
$playerNavigation = $context->getPlayerNavigation();
$platformFilterOptions = $context->getPlatformFilterOptions();
$platformFilterRenderer = PlayerPlatformFilterRenderer::createDefault();
$playerStatusNotice = null;

if ($context->shouldShowFlaggedMessage()) {
    $playerStatusNotice = PlayerStatusNotice::flagged(
        (string) $player['online_id'],
        isset($player['account_id']) ? (string) $player['account_id'] : null
    );
} elseif ($context->shouldShowPrivateMessage()) {
    $playerStatusNotice = PlayerStatusNotice::privateProfile();
}

$title = $context->getTitle();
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
                    href="<?= Html::escape(PlayerUrlBuilder::playerReportPath($player['online_id'])); ?>">Report
                    Player</a>
            </div>

            <div class="col-12 col-lg-6 mb-3 text-center">
                <?php require __DIR__ . '/player_navigation.php'; ?>
            </div>

            <div class="col-12 col-lg-3 mb-3">
                <?= $platformFilterRenderer->render($platformFilterOptions); ?>
            </div>
        </div>
    </div>

    <div class="row">
        <?php
        if ($playerStatusNotice !== null) {
            ?>
            <div class="col-12 text-center">
                <h3><?= $playerStatusNotice->getMessage(); ?></h3>
            </div>
            <?php
        } elseif ($context->shouldShowRandomGames()) {
            foreach ($randomGames as $game) {
                $gameLink = $game->getGameLink($player["online_id"]);
                ?>
                <div class="col-md-6 col-xl-3">
                    <div class="bg-body-tertiary p-3 rounded mb-3 text-center vstack gap-1">
                        <div class="vstack gap-1">
                            <!-- image, platforms -->
                            <div>
                                <div class="card">
                                    <div class="d-flex justify-content-center align-items-center"
                                        style="min-height: 11.5rem;">
                                        <a href="/game/<?= Html::escape($gameLink); ?>">
                                            <img class="card-img object-fit-scale" style="height: 11.5rem;"
                                                src="/img/title/<?= Html::escape($game->getIconUrl()); ?>"
                                                alt="<?= Html::escape($game->getName()); ?>">
                                            <div class="card-img-overlay d-flex align-items-end p-2">
                                                <?php
                                                foreach ($game->getPlatforms() as $platform) {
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
                                <?= number_format($game->getOwners()); ?> <?=
                                    ($game->getOwners() > 1 ? 'owners' : 'owner');
                                ?> (<?= $game->getDifficulty(); ?>%)
                            </div>

                            <!-- name -->
                            <div class="text-center">
                                <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
                                    href="/game/<?= Html::escape($gameLink); ?>">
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

                            <!-- rarity (meta) points -->
                            <div>
                                <?php
                                echo number_format($game->getRarityPoints()) . " Rarity Points";
                                ?>
                            </div>

                            <!-- rarity (in-game) points -->
                            <div>
                                <?php
                                echo number_format($game->getInGameRarityPoints()) . " Difficulty Points";
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php
            }
        }
        ?>
    </div>
</main>

<?php
require_once("footer.php");
?>
