<?php

declare(strict_types=1);

use PSN100\CheatDetection\PlayerCheatGameRepository;
use PSN100\CheatDetection\PlayerCheatGamesRenderer;
use PSN100\Html;
use PSN100\Image\Thumbnail;
use PSN100\ListControlsRenderer;
use PSN100\PageMetaData;
use PSN100\PaginationRenderer;
use PSN100\Player;
use PSN100\PlayerGamesFilter;
use PSN100\PlayerGamesService;
use PSN100\PlayerLevel;
use PSN100\PlayerNotices;
use PSN100\PlayerPage;
use PSN100\PlayerStatus;
use PSN100\PlayerSummaryService;
use PSN100\RequestParameter;

/**
 * The games of a player.
 *
 * @var PDO $database
 * @var PaginationRenderer $paginationRenderer
 * @var Player $player
 * @var PlayerPage $playerPage
 */

$filter = PlayerGamesFilter::fromQuery($_GET);
$playerGamesService = new PlayerGamesService($database);
$paginator = $playerGamesService->createPaginator(
    $player,
    $filter,
    RequestParameter::toPage($_GET['page'] ?? null)
);
$playerGames = $playerGamesService->getGames($player, $filter, $paginator);
$playerSummary = new PlayerSummaryService($database)->getSummary($player);
$cheatGames = $player->status->isFlagged()
    ? new PlayerCheatGameRepository($database)->findForAccount($player->accountId)
    : [];
$restriction = PlayerNotices::getRestriction($player);
$listControls = new ListControlsRenderer();

$title = "{$player->onlineId}'s Trophy Progress ~ PSN 100%";
$metaData = new PageMetaData(
    title: $title,
    description: match ($player->status) {
        PlayerStatus::FLAGGED => 'The player is flagged as a cheater.',
        PlayerStatus::PRIVATE_PROFILE => 'The player is private.',
        default => sprintf(
            'Level %s ~ %d Unique Games ~ %d Unique Platinums',
            new PlayerLevel($player->level, $player->progress)->getText(),
            $playerSummary->games ?? 0,
            $player->trophies->platinum
        ),
    },
    image: "/img/avatar/{$player->avatarUrl}",
    url: $playerPage->getPath($player->onlineId)
);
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
                        <input type="text" name="search" class="form-control rounded-start" placeholder="Game..."
                            value="<?= Html::escape($filter->search); ?>"
                            aria-label="Text input to search for a game within the player">
                        <?= $listControls->renderFilterMenu($filter->getCheckboxes()); ?>
                        <?= $listControls->renderSortBox($filter->getSorts(), $filter->sort); ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12 mb-3">
            <div class="bg-body-tertiary p-3 rounded">
                <div class="table-responsive-xxl">
                    <table class="table">
                        <thead>
                            <tr class="text-uppercase">
                                <th scope="col">Game</th>
                                <th scope="col" class="text-center">Platform</th>
                                <th scope="col" class="text-center">Progress</th>
                                <th scope="col" class="text-center">Points</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if ($cheatGames !== []) { ?>
                                <?= new PlayerCheatGamesRenderer()->render($cheatGames, $player->onlineId, 4); ?>
                            <?php } elseif ($restriction !== null) { ?>
                                <tr>
                                    <td colspan="4" class="text-center">
                                        <h3><?= $restriction; ?></h3>
                                    </td>
                                </tr>
                            <?php } ?>

                            <?php
                            foreach ($playerGames as $playerGame) {
                                $game = $playerGame->game;
                                $isCompleted = $playerGame->progress->isCompleted();
                                $warning = $game->status->warningMessage();
                                $rowAttributes = match (true) {
                                    $warning !== null => sprintf(
                                        ' class="table-warning" title="%s"',
                                        Html::escape($warning)
                                    ),
                                    $isCompleted => ' class="table-success"',
                                    default => '',
                                };
                                ?>
                                <tr<?= $rowAttributes; ?>>
                                    <td scope="row">
                                        <div class="hstack gap-3">
                                            <img src="<?= Html::escape(Thumbnail::getPath($game->getIconPath())); ?>"
                                                loading="lazy" alt="<?= Html::escape($game->name); ?>" width="100"
                                                style="aspect-ratio: auto <?= $game->getIconRatio(); ?>;">

                                            <div class="vstack">
                                                <span>
                                                    <a class="link-underline link-underline-opacity-0
                                                        link-underline-opacity-100-hover"
                                                        href="<?=
                                                            Html::escape($game->getPath($player->onlineId));
                                                        ?>"><?= Html::escape($game->name); ?></a>
                                                </span>

                                                <span class="js-localized-date" data-timestamp="<?=
                                                    Html::escape($playerGame->lastUpdatedDate);
                                                ?>"></span>

                                                <?php
                                                if ($playerGame->completionLabel !== null) {
                                                    echo '<br>' . $playerGame->completionLabel;
                                                }
                                                ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="align-middle text-center"><?=
                                        $game->renderPlatforms('me-1 mb-1');
                                    ?></td>
                                    <td class="align-middle text-center" style="white-space: nowrap; width: 10rem;">
                                        <div class="vstack gap-1">
                                            <div><?= $playerGame->progress->trophies->render(); ?></div>
                                            <?= $playerGame->progress->renderBar(match (true) {
                                                !$game->isCounted() => 'bg-warning',
                                                $isCompleted => 'bg-success',
                                                default => '',
                                            }); ?>
                                        </div>
                                    </td>
                                    <td class="align-middle text-center">
                                        <?php
                                        if ($game->isCounted()) {
                                            foreach ($playerGame->getPoints() as $label => [$points, $maxPoints]) {
                                                echo '<div>' . number_format($points)
                                                    . ($isCompleted ? '' : '/' . number_format($maxPoints))
                                                    . ' <span class="text-body-secondary small">'
                                                    . $label . '</span></div>';
                                            }
                                        } else {
                                            echo $game->renderStatus();
                                        }
                                        ?>
                                    </td>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?= $paginationRenderer->renderListFooter($paginator, $filter->getQuery(), 'Player games navigation'); ?>
</main>

<?php
require_once("footer.php");
?>
