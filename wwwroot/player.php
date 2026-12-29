<?php

declare(strict_types=1);

use PSN100\CheatDetection\PlayerCheatGameRepository;
use PSN100\CheatDetection\PlayerCheatGamesRenderer;
use PSN100\Html;
use PSN100\PlayerGamesPageContext;
use PSN100\PlayerGamesSort;
use PSN100\PlayerPageAccessGuard;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PlayerRouteView;
use PSN100\PlayerStatusNotice;

$playerPageAccessGuard = PlayerPageAccessGuard::fromAccountId($accountId ?? null);
$accountId = $playerPageAccessGuard->requireAccountId();

$pageContext = PlayerGamesPageContext::fromGlobals(
    $database,
    $player,
    (int) $accountId,
    $_GET ?? []
);

$playerSummary = $pageContext->getPlayerSummary();
$playerGamesFilter = $pageContext->getFilter();
$playerGamesPage = $pageContext->getPlayerGamesPage();
$playerGames = $pageContext->getGames();
$metaData = $pageContext->getMetaData();
$playerSearch = $pageContext->getSearch();
$playerNavigation = $pageContext->getPlayerNavigation();
$platformFilterOptions = $pageContext->getPlatformFilterOptions();
$platformFilterRenderer = PlayerPlatformFilterRenderer::createDefault();
$playerOnlineId = $pageContext->getPlayerOnlineId();
$playerAccountId = $pageContext->getPlayerAccountId();
$playerStatusNotice = null;
$playerCheatGames = [];

if ($pageContext->isPlayerFlagged()) {
    $playerStatusNotice = PlayerStatusNotice::flagged($playerOnlineId, (string) $playerAccountId);
    $playerCheatGames = (new PlayerCheatGameRepository($database))->findForAccount($playerAccountId);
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
                    href="<?= Html::escape(PlayerRouteView::Report->getPath($playerOnlineId)); ?>">Report Player</a>
            </div>

            <div class="col-12 col-lg-6 mb-3 text-center">
                <?php require __DIR__ . '/player_navigation.php'; ?>
            </div>

            <div class="col-12 col-lg-3 mb-3">
                <form>
                    <div class="input-group d-flex justify-content-end">
                        <input type="text" name="search" class="form-control rounded-start" placeholder="Game..."
                            value="<?= Html::escape($playerSearch); ?>"
                            aria-label="Text input to search for a game within the player">

                        <button class="btn btn-outline-secondary dropdown-toggle" type="button"
                            data-bs-toggle="dropdown" aria-expanded="false">Filter</button>
                        <ul class="dropdown-menu p-2">
                            <li>
                                <div class="form-check">
                                    <input class="form-check-input"
                                        type="checkbox"<?=
                                            ($playerGamesFilter->isCompletedSelected() ? " checked" : "")
                                        ?>
                                        value="true" data-auto-submit id="filterCompletedGames"
                                        name="completed">
                                    <label class="form-check-label" for="filterCompletedGames">
                                        100% (All)
                                    </label>
                                </div>
                            </li>
                            <li>
                                <div class="form-check">
                                    <input class="form-check-input"
                                        type="checkbox"<?= ($playerGamesFilter->isBaseSelected() ? " checked" : "") ?>
                                        value="true" data-auto-submit id="filterBase" name="base">
                                    <label class="form-check-label" for="filterBase">
                                        100% (Base)
                                    </label>
                                </div>
                            </li>
                            <?= $platformFilterRenderer->renderOptionItems($platformFilterOptions); ?>
                            <li>
                                <div class="form-check">
                                    <input class="form-check-input"
                                        type="checkbox"<?=
                                            ($playerGamesFilter->isUncompletedSelected() ? " checked" : "")
                                        ?>
                                        value="true" data-auto-submit id="filterUncompletedGames"
                                        name="uncompleted">
                                    <label class="form-check-label" for="filterUncompletedGames">
                                        Uncompleted Games
                                    </label>
                                </div>
                            </li>
                        </ul>

                        <select class="form-select" name="sort" aria-label="Sort by" data-auto-submit>
                            <option disabled>Sort by...</option>
                            <option value="<?= PlayerGamesSort::Search->value; ?>"<?=
                                ($playerGamesFilter->isSort(PlayerGamesSort::Search) ? ' selected' : '');
                            ?>>Best
                                Match</option>
                            <option value="<?= PlayerGamesSort::Date->value; ?>"<?=
                                ($playerGamesFilter->isSort(PlayerGamesSort::Date) ? ' selected' : '');
                            ?>>Date</option>
                            <option value="<?= PlayerGamesSort::Difficulty->value; ?>"<?=
                                ($playerGamesFilter->isSort(PlayerGamesSort::Difficulty) ? ' selected' : '');
                            ?>>Difficulty</option>
                            <option value="<?= PlayerGamesSort::MaxDifficulty->value; ?>"<?=
                                ($playerGamesFilter->isSort(PlayerGamesSort::MaxDifficulty) ? ' selected' : '');
                            ?>>Max
                                Difficulty</option>
                            <option value="<?= PlayerGamesSort::MaxRarity->value; ?>"<?=
                                ($playerGamesFilter->isSort(PlayerGamesSort::MaxRarity) ? ' selected' : '');
                            ?>>Max
                                Rarity</option>
                            <option value="<?= PlayerGamesSort::Name->value; ?>"<?=
                                ($playerGamesFilter->isSort(PlayerGamesSort::Name) ? ' selected' : '');
                            ?>>Name</option>
                            <option value="<?= PlayerGamesSort::Rarity->value; ?>"<?=
                                ($playerGamesFilter->isSort(PlayerGamesSort::Rarity) ? ' selected' : '');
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
                            <?php
                            if ($playerCheatGames !== []) {
                                echo (new PlayerCheatGamesRenderer())->render(
                                    $playerCheatGames,
                                    $playerOnlineId,
                                    4
                                );
                            } elseif ($playerStatusNotice !== null) {
                                ?>
                                <tr>
                                    <td colspan="4" class="text-center">
                                        <h3><?= $playerStatusNotice->getMessage(); ?></h3>
                                    </td>
                                </tr>
                                <?php
                            } else {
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
                                                <img src="<?= Html::escape($game->getIconPath()); ?>"
                                                    alt="<?= Html::escape($game->name); ?>" width="100" />

                                                <div class="vstack">
                                                    <span>
                                                        <a class="link-underline link-underline-opacity-0
                                                            link-underline-opacity-100-hover"
                                                            href="<?=
                                                                Html::escape($game->getPath($playerOnlineId));
                                                            ?>"><?= Html::escape($game->name); ?></a>
                                                    </span>

                                                    <span
                                                        class="js-localized-date"
                                                        data-timestamp="<?=
                                                            Html::escape($playerGame->lastUpdatedDate);
                                                        ?>"
                                                    ></span>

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
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?= $paginationRenderer->renderListFooter(
        $playerGamesPage->getPaginator(),
        $playerGamesFilter->getFilterParameters(),
        'Player games navigation'
    ); ?>
</main>

<?php
require_once("footer.php");
?>
