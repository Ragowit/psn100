<?php

declare(strict_types=1);

use PSN100\CountryFilterOptions;
use PSN100\CountryFilterRenderer;
use PSN100\CountryFilterRepository;
use PSN100\GameRecentPlayersPageContext;
use PSN100\GameRecentPlayersView;
use PSN100\Html;

$pageContext = GameRecentPlayersPageContext::fromGlobals(
    $database,
    $utility,
    isset($gameId) ? (int) $gameId : null,
    isset($player) ? (string) $player : null,
    $_GET ?? []
);

if ($pageContext->shouldRedirect()) {
    header('Location: ' . $pageContext->getRedirectLocation(), true, $pageContext->getRedirectStatusCode());
    exit();
}

$game = $pageContext->getGame();
$gameHeaderData = $pageContext->getGameHeaderData();
$filter = $pageContext->getFilter();
$countryFilterOptions = CountryFilterOptions::fromCountryCodes(
    (new CountryFilterRepository($database))->findCountryCodes(),
    $filter->getCountry(),
    $utility
);
$view = $filter->getView();
$recentPlayers = $pageContext->getRecentPlayers();
$accountId = $pageContext->getPlayerAccountId();
$gamePlayer = $pageContext->getGamePlayer();
$gameSlug = $pageContext->getGameSlug();
$encodedGamePlayer = isset($player) ? '/' . rawurlencode((string) $player) : '';

$title = $pageContext->getTitle();
require_once("header.php");

?>

<main class="container">
    <?php
    require_once("game_header.php");
    ?>

    <div class="p-3 mb-3">
        <div class="row">
            <div class="col-3">
            </div>

            <div class="col-6 text-center">
                <div class="btn-group">
                    <a class="btn btn-outline-primary"
                        href="/game/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Trophies</a>
                    <a class="btn btn-outline-primary"
                        href="/game-leaderboard/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Leaderboard</a>
                    <a class="btn btn-primary active"
                        href="/game-recent-players/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Recent
                        Players</a>
                    <a class="btn btn-outline-primary"
                        href="/game-history/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">History</a>
                </div>
            </div>

            <div class="col-3">
            </div>
        </div>
    </div>

    <div class="bg-body-tertiary p-3 rounded">
        <div class="row">
            <div class="col-12 mb-3 d-flex flex-wrap justify-content-center align-items-center gap-3">
                <div class="btn-group btn-group-sm" role="group" aria-label="Recent players view">
                    <?php
                    $viewOptions = [
                        'All players' => GameRecentPlayersView::All,
                        'Latest 100%' => GameRecentPlayersView::Completed,
                    ];
                    foreach ($viewOptions as $viewLabel => $viewOption) {
                        $viewQuery = http_build_query($filter->withView($viewOption));
                        $viewClass = $filter->isView($viewOption) ? 'btn-primary active' : 'btn-outline-primary';
                        ?>
                        <a class="btn <?= $viewClass; ?>"
                            href="?<?= Html::escape($viewQuery); ?>"><?= Html::escape($viewLabel); ?></a>
                        <?php
                    }
                    ?>
                </div>
                <?= (new CountryFilterRenderer())->render($countryFilterOptions, $filter->withCountry(null)); ?>
            </div>

            <div class="col-12">
                <div class="table-responsive-xxl">
                    <table class="table">
                        <thead>
                            <tr class="text-uppercase">
                                <th scope="col"></th>
                                <th scope="col">User</th>
                                <th scope="col" class="text-center"><?=
                                    $view === GameRecentPlayersView::Completed ? 'Completed' : 'Date';
                                ?></th>
                                <th scope="col" class="text-center">Progress</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php
                            foreach ($recentPlayers as $index => $recentPlayer) {
                                $rank = $index + 1;
                                $countryName = Html::escape($recentPlayer->getCountryName($utility));
                                $paramsAvatar = $recentPlayer->getAvatarQueryParameters($filter);
                                $paramsCountry = $recentPlayer->getCountryQueryParameters($filter);
                                ?>
                                <tr<?= $recentPlayer->matchesAccountId($accountId) ? " class='table-primary'" : ""; ?>>
                                    <th class="align-middle" style="width: 2rem;" scope="row"><?= $rank; ?></th>

                                    <td>
                                        <div class="hstack gap-3">
                                            <div>
                                                <a href="?<?= http_build_query($paramsAvatar); ?>">
                                                    <img src="/img/avatar/<?=
                                                        Html::escape($recentPlayer->getAvatarUrl());
                                                    ?>"
                                                        alt="" height="50" width="50" />
                                                </a>
                                            </div>

                                            <div>
                                                <a class="link-underline link-underline-opacity-0
                                                    link-underline-opacity-100-hover"
                                                    href="/game/<?= $gameSlug; ?>/<?=
                                                        rawurlencode($recentPlayer->getOnlineId());
                                                    ?>"><?= Html::escape($recentPlayer->getOnlineId()); ?></a>
                                                <?php if ($recentPlayer->hasHiddenTrophies()) { ?>
                                                    <span style='color: #9d9d9d; font-weight: bold;'>(H)</span>
                                                <?php } ?>
                                            </div>

                                            <div class="ms-auto">
                                                <a href="?<?= http_build_query($paramsCountry); ?>">
                                                    <img src="/img/country/<?=
                                                        Html::escape($recentPlayer->getCountryCode());
                                                    ?>.svg"
                                                        alt="<?= $countryName; ?>" title="<?= $countryName; ?>"
                                                        height="50" width="50" style="border-radius: 50%;" />
                                                </a>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="align-middle text-center" style="white-space: nowrap; width: 5rem;">
                                        <span
                                            class="js-recent-player-date"
                                            data-timestamp="<?= Html::escape($recentPlayer->getDisplayDate($view)); ?>"
                                            data-line-break="1"
                                        ></span>
                                    </td>

                                    <td class="align-middle text-center" style="white-space: nowrap; width: 10rem;">
                                        <div class="vstack gap-1">
                                            <div>
                                                <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                                                    <span class="trophy-platinum"><?=
                                                        $recentPlayer->getPlatinumCount();
                                                    ?></span>
                                                    &bull; <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                                                    <span class="trophy-gold"><?=
                                                        $recentPlayer->getGoldCount();
                                                    ?></span>
                                                    &bull; <img src="/img/trophy-silver.svg" alt="Silver" height="18">
                                                    <span class="trophy-silver"><?=
                                                        $recentPlayer->getSilverCount();
                                                    ?></span>
                                                    &bull; <img src="/img/trophy-bronze.svg" alt="Bronze" height="18">
                                                    <span class="trophy-bronze"><?=
                                                        $recentPlayer->getBronzeCount();
                                                    ?></span>
                                            </div>

                                            <div>
                                                <div class="progress" role="progressbar"
                                                    aria-label="Player game progress"
                                                    aria-valuenow="<?= $recentPlayer->getProgress(); ?>"
                                                    aria-valuemin="0" aria-valuemax="100">
                                                    <div class="progress-bar"
                                                        style="width: <?= $recentPlayer->getProgress(); ?>%"><?=
                                                            $recentPlayer->getProgress();
                                                        ?>%</div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                            }

                            if ($recentPlayers === []) {
                                ?>
                                <tr>
                                    <td colspan="4" class="text-center"><?=
                                        $view === GameRecentPlayersView::Completed
                                            ? 'No players have reached 100% yet.'
                                            : 'No recent players.';
                                    ?></td>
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
</main>

<?php
require_once("footer.php");
?>
