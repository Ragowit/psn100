<?php

declare(strict_types=1);

use PSN100\CheatDetection\PlayerCheatGameRepository;
use PSN100\CheatDetection\PlayerCheatGamesRenderer;
use PSN100\Html;
use PSN100\PlayerGamesPageContext;
use PSN100\PlayerGamesSort;
use PSN100\PlayerPageAccessGuard;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PlayerStatusNotice;
use PSN100\PlayerUrlBuilder;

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
                    href="<?= Html::escape(PlayerUrlBuilder::playerReportPath($playerOnlineId)); ?>">Report Player</a>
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
                                        value="true" onChange="this.form.submit()" id="filterCompletedGames"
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
                                        value="true" onChange="this.form.submit()" id="filterBase" name="base">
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
                                        value="true" onChange="this.form.submit()" id="filterUncompletedGames"
                                        name="uncompleted">
                                    <label class="form-check-label" for="filterUncompletedGames">
                                        Uncompleted Games
                                    </label>
                                </div>
                            </li>
                        </ul>

                        <select class="form-select" name="sort" onChange="this.form.submit()">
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
                                echo (new PlayerCheatGamesRenderer($utility))->render(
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
                                    $rowClass = $playerGame->getRowClass();
                                    $rowTitle = $playerGame->getRowTitle();
                                    $rowAttributes = '';
                                    if ($rowClass !== null) {
                                        $rowAttributes .= ' class="' . $rowClass . '"';
                                    }
                                    if ($rowTitle !== null) {
                                        $rowAttributes .= ' title="' . $rowTitle . '"';
                                    }
                                    ?>
                                    <tr<?= $rowAttributes; ?>>
                                        <td scope="row">
                                            <div class="hstack gap-3">
                                                <img src="/img/title/<?=
                                                    Html::escape($playerGame->getIconFileName());
                                                ?>"
                                                    alt="<?= Html::escape($playerGame->getName()); ?>" width="100" />

                                                <div class="vstack">
                                                    <span>
                                                        <a class="link-underline link-underline-opacity-0
                                                            link-underline-opacity-100-hover"
                                                            href="<?=
                                                                Html::escape(PlayerUrlBuilder::gamePlayerPath(
                                                                    $playerGame->getId() . '-' . $utility->slugify(
                                                                        $playerGame->getName()
                                                                    ),
                                                                    $playerOnlineId
                                                                ));
                                                                    ?>">
                                                            <?= Html::escape($playerGame->getName()); ?>
                                                        </a>
                                                    </span>

                                                    <span
                                                        class="js-localized-date"
                                                        data-timestamp="<?=
                                                            Html::escape($playerGame->getLastUpdatedDate());
                                                        ?>"
                                                    ></span>

                                                    <?php
                                                    $completionLabel = $playerGame->getCompletionDurationLabel();
                                                    if ($completionLabel !== null) {
                                                        echo '<br>' . $completionLabel;
                                                    }
                                                    ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="align-middle text-center">
                                            <?php
                                            foreach ($playerGame->getPlatforms() as $platform) {
                                                echo "<span class=\"badge rounded-pill text-bg-primary p-2 me-1 mb-1\">"
                                                    . Html::escape($platform) . "</span> ";
                                            }
                                            ?>
                                        </td>
                                        <td class="align-middle text-center" style="white-space: nowrap; width: 10rem;">
                                            <div class="vstack gap-1">
                                                <div>
                                                    <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                                                        <span class="trophy-platinum"><?=
                                                            $playerGame->getPlatinum();
                                                        ?></span>
                                                        &bull; <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                                                        <span class="trophy-gold"><?= $playerGame->getGold(); ?></span>
                                                        &bull; <img src="/img/trophy-silver.svg" alt="Silver"
                                                        height="18">
                                                        <span class="trophy-silver"><?=
                                                            $playerGame->getSilver();
                                                        ?></span>
                                                        &bull; <img src="/img/trophy-bronze.svg" alt="Bronze"
                                                        height="18">
                                                        <span class="trophy-bronze"><?=
                                                            $playerGame->getBronze();
                                                        ?></span>
                                                </div>

                                                <div>
                                                    <?php
                                                    $progressBarClasses = 'progress-bar';
                                                    if (!$playerGame->isActive()) {
                                                        $progressBarClasses .= ' bg-warning';
                                                    } elseif ($playerGame->isCompleted()) {
                                                        $progressBarClasses .= ' bg-success';
                                                    }
                                                    ?>
                                                    <div class="progress" role="progressbar"
                                                        aria-label="Player game progress"
                                                        aria-valuenow="<?= $playerGame->getProgress(); ?>"
                                                        aria-valuemin="0" aria-valuemax="100">
                                                        <div class="<?= $progressBarClasses; ?>"
                                                            style="width: <?= $playerGame->getProgress(); ?>%">
                                                            <?= $playerGame->getProgress(); ?>%
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="align-middle text-center">
                                            <?php
                                            if ($playerGame->shouldShowRarityPoints()) {
                                                echo number_format($playerGame->getTrophyPoints());
                                                if (!$playerGame->isCompleted()) {
                                                    echo '/' . number_format($playerGame->getMaxTrophyPoints());
                                                }
                                                echo ' <span class="text-body-secondary small">Trophy</span>';

                                                echo '<div>'
                                                    . number_format($playerGame->getRarityPoints());
                                                if (!$playerGame->isCompleted()) {
                                                    echo '/' . number_format($playerGame->getMaxRarityPoints());
                                                }
                                                echo ' <span class="text-body-secondary small">Rarity</span></div>';

                                                echo '<div>'
                                                    . number_format($playerGame->getInGameRarityPoints());
                                                if (!$playerGame->isCompleted()) {
                                                    echo '/' . number_format($playerGame->getMaxInGameRarityPoints());
                                                }
                                                echo ' <span class="text-body-secondary small">Difficulty</span></div>';
                                            } else {
                                                $statusBadge = $playerGame->getStatusBadge();
                                                if ($statusBadge !== null) {
                                                    echo '<span class="' . $statusBadge->getCssClass() . '" title="'
                                                        . $statusBadge->getTooltip() . '">'
                                                        . $statusBadge->getLabel() . '</span>';
                                                }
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

    <div class="row">
        <div class="col-12">
            <p class="text-center">
                <?= $playerGamesPage->getRangeStart(); ?>-<?= $playerGamesPage->getRangeEnd(); ?> of
                    <?= number_format($playerGamesPage->getTotalGames()); ?>
            </p>
        </div>
        <div class="col-12">
            <?= $paginationRenderer->render(
                $playerGamesPage->getCurrentPage(),
                $playerGamesPage->getLastPage(),
                static fn (int $pageNumber): array => $playerGamesPage->getPageQueryParameters($pageNumber),
                'Player games navigation'
            ); ?>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
