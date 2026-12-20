<?php

declare(strict_types=1);

use PSN100\CountryFilterOptions;
use PSN100\CountryFilterRenderer;
use PSN100\CountryFilterRepository;
use PSN100\GameLeaderboardPageContext;
use PSN100\GameLeaderboardSort;
use PSN100\GamePlayerProgressService;
use PSN100\Html;

$pageContext = GameLeaderboardPageContext::fromGlobals(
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
$isFastest = $filter->isSort(GameLeaderboardSort::Fastest);
$totalPlayers = $pageContext->getTotalPlayers();
$currentPage = $pageContext->getCurrentPage();
$limit = $pageContext->getLimit();
$offset = $pageContext->getOffset();
$totalPagesCount = $pageContext->getTotalPagesCount();
$rows = $pageContext->getRows();
$accountId = $pageContext->getPlayerAccountId();
$gamePlayer = $accountId !== null
    ? (new GamePlayerProgressService($database))->getGamePlayer($game->getNpCommunicationId(), $accountId)
    : null;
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
                    <a class="btn btn-primary active"
                        href="/game-leaderboard/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Leaderboard</a>
                    <a class="btn btn-outline-primary"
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
                <div class="btn-group btn-group-sm" role="group" aria-label="Leaderboard ranking">
                    <?php
                    $sortOptions = [
                        'Progress' => GameLeaderboardSort::Progress,
                        'Fastest 100%' => GameLeaderboardSort::Fastest,
                    ];
                    foreach ($sortOptions as $sortLabel => $sortOption) {
                        $sortQuery = http_build_query($filter->withSort($sortOption));
                        $sortClass = $filter->isSort($sortOption) ? 'btn-primary active' : 'btn-outline-primary';
                        ?>
                        <a class="btn <?= $sortClass; ?>"
                            href="?<?= Html::escape($sortQuery); ?>"><?= Html::escape($sortLabel); ?></a>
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
                                <th scope="col">Rank</th>
                                <th scope="col">User</th>
                                <?php if ($isFastest) { ?>
                                    <th scope="col" class="text-center">Time</th>
                                    <th scope="col" class="text-center">Completed</th>
                                <?php } else { ?>
                                    <th scope="col" class="text-center">Date</th>
                                <?php } ?>
                                <th scope="col" class="text-center">Progress</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php
                            $rank = $offset;
                            foreach ($rows as $row) {
                                $countryName = Html::escape($row->getCountryName($utility));
                                $paramsAvatar = $row->getAvatarQueryParameters($filter);
                                $paramsCountry = $row->getCountryQueryParameters($filter);
                                $playerName = $row->getOnlineId();
                                $playerUrl = '/game/' . $gameSlug . '/' . rawurlencode($playerName);
                                $dateValue = $isFastest
                                    ? ($row->getLastTrophyDate() ?? $row->getLastKnownDate())
                                    : $row->getLastKnownDate();
                                ?>
                                <tr<?= $row->matchesAccountId($accountId) ? " class='table-primary'" : ""; ?>>
                                    <th class="align-middle" style="width: 2rem;" scope="row"><?= ++$rank; ?></th>

                                    <td>
                                        <div class="hstack gap-3">
                                            <div>
                                                <a href="?<?= http_build_query($paramsAvatar); ?>">
                                                    <img src="/img/avatar/<?= Html::escape($row->getAvatarUrl()); ?>"
                                                        alt="" height="50" width="50" />
                                                </a>
                                            </div>

                                            <div>
                                                <a class="link-underline link-underline-opacity-0
                                                    link-underline-opacity-100-hover" href="<?= $playerUrl; ?>">
                                                    <?= Html::escape($playerName); ?>
                                                </a>
                                                <?php if ($row->hasHiddenTrophies()) { ?>
                                                    <span style='color: #9d9d9d; font-weight: bold;'>(H)</span>
                                                <?php } ?>
                                            </div>

                                            <div class="ms-auto">
                                                <a href="?<?= http_build_query($paramsCountry); ?>">
                                                    <img src="/img/country/<?=
                                                        Html::escape($row->getCountryCode());
                                                    ?>.svg"
                                                        alt="<?= $countryName; ?>" title="<?= $countryName; ?>"
                                                        height="50" width="50" style="border-radius: 50%;" />
                                                </a>
                                            </div>
                                        </div>
                                    </td>

                                    <?php if ($isFastest) { ?>
                                        <td class="align-middle text-center">
                                            <?= Html::escape($row->getCompletionTime() ?? ''); ?>
                                        </td>
                                    <?php } ?>

                                    <td class="align-middle text-center" style="white-space: nowrap; width: 5rem;">
                                        <span
                                            class="js-leaderboard-date"
                                            data-timestamp="<?= Html::escape($dateValue); ?>"
                                            data-line-break="1"
                                        ></span>
                                    </td>

                                    <td class="align-middle text-center" style="white-space: nowrap; width: 10rem;">
                                        <div class="vstack gap-1">
                                            <div>
                                                <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                                                    <span class="trophy-platinum"><?=
                                                        $row->getPlatinumCount();
                                                    ?></span>
                                                    &bull; <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                                                    <span class="trophy-gold"><?= $row->getGoldCount(); ?></span> &bull;
                                                    <img src="/img/trophy-silver.svg" alt="Silver" height="18">
                                                    <span class="trophy-silver"><?= $row->getSilverCount(); ?></span>
                                                    &bull; <img src="/img/trophy-bronze.svg" alt="Bronze" height="18">
                                                    <span class="trophy-bronze"><?= $row->getBronzeCount(); ?></span>
                                            </div>

                                            <div>
                                                <div class="progress" role="progressbar"
                                                    aria-label="Player game progress"
                                                    aria-valuenow="<?= $row->getProgress(); ?>" aria-valuemin="0"
                                                    aria-valuemax="100">
                                                    <div class="progress-bar"
                                                        style="width: <?= $row->getProgress(); ?>%">
                                                        <?= $row->getProgress(); ?>%
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                            }

                            if ($rows === [] && $isFastest) {
                                ?>
                                <tr>
                                    <td colspan="5" class="text-center">No players have reached 100% yet.</td>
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

    <div class="row">
        <div class="col-12">
            <p class="text-center">
                <?= ($totalPlayers === 0 ? "0" : $offset + 1); ?>-<?= min($offset + $limit, $totalPlayers); ?> of
                    <?= number_format($totalPlayers) ?>
            </p>
        </div>
        <div class="col-12">
            <?= $paginationRenderer->render(
                $currentPage,
                $totalPagesCount,
                static fn (int $pageNumber): array => $filter->withPage($pageNumber),
                'Game Leaderboard page navigation'
            ); ?>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
