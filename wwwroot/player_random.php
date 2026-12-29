<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\PlayerPageAccessGuard;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PlayerRandomGamesPageContext;
use PSN100\PlayerRouteView;
use PSN100\PlayerStatusNotice;

$playerPageAccessGuard = PlayerPageAccessGuard::fromAccountId($accountId ?? null);
$accountId = $playerPageAccessGuard->requireAccountId();

$context = PlayerRandomGamesPageContext::fromGlobals(
    $database,
    $player,
    (int) $accountId,
    $_GET ?? []
);

$playerRandomGamesFilter = $context->getFilter();
$playerSummary = $context->getPlayerSummary();
$randomGames = $context->getRandomGames();
$playerOnlineId = (string) $player['online_id'];
$playerNavigation = $context->getPlayerNavigation();
$platformFilterOptions = $context->getPlatformFilterOptions();
$platformFilterRenderer = PlayerPlatformFilterRenderer::createDefault();
$playerStatusNotice = null;

if ($context->shouldShowFlaggedMessage()) {
    $playerStatusNotice = PlayerStatusNotice::flagged(
        $playerOnlineId,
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
                    href="<?= Html::escape(PlayerRouteView::Report->getPath($playerOnlineId)); ?>">Report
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
            foreach ($randomGames as $index => $item) {
                ?>
                <div class="col-md-6 col-xl-3">
                    <div class="bg-body-tertiary p-3 rounded mb-3 text-center vstack gap-1">
                        <?php require __DIR__ . '/game_card.php'; ?>

                        <div><?= number_format($item->rarityPoints); ?> Rarity Points</div>
                        <div><?= number_format($item->inGameRarityPoints); ?> Difficulty Points</div>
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
