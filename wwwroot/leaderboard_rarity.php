<?php

declare(strict_types=1);

use PSN100\CountryFilterOptions;
use PSN100\CountryFilterRenderer;
use PSN100\CountryFilterRepository;
use PSN100\Html;
use PSN100\Leaderboard\RarityLeaderboardPageContext;
use PSN100\PlayerUrlBuilder;

$rarityLeaderboardPageContext = RarityLeaderboardPageContext::fromGlobals($database, $utility, $_GET ?? []);
$title = $rarityLeaderboardPageContext->getTitle();
require_once("header.php");

$playerLeaderboardPage = $rarityLeaderboardPageContext->getLeaderboardPage();
$rows = $rarityLeaderboardPageContext->getRows();
$filterParameters = $rarityLeaderboardPageContext->getFilterQueryParameters();
$countryFilterOptions = CountryFilterOptions::fromCountryCodes(
    (new CountryFilterRepository($database))->findCountryCodes(),
    $rarityLeaderboardPageContext->getSelectedCountry(),
    $utility
);
$shouldShowCountryRank = $rarityLeaderboardPageContext->shouldShowCountryRank();
?>

<main class="container">
    <div class="row">
        <div class="col-6">
            <h1>PSN Rarity Leaderboard</h1>
        </div>
        <div class="col-6 d-flex justify-content-end">
            <div class="bg-body-tertiary p-3 rounded d-flex flex-wrap align-items-center gap-3">
                <?= (new CountryFilterRenderer())->render($countryFilterOptions, $filterParameters); ?>
                <div class="btn-group">
                    <a class="btn btn-outline-primary"
                        href="/leaderboard/trophy?<?= http_build_query($filterParameters); ?>">Trophy</a>
                    <a class="btn btn-primary active" href="/leaderboard/rarity">Rarity</a>
                    <a class="btn btn-outline-primary"
                        href="/leaderboard/difficulty?<?= http_build_query($filterParameters); ?>">Difficulty</a>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-body-tertiary p-3 rounded mt-3">
        <div class="row">
            <div class="col-12">
                <div class="table-responsive-xxl">
                    <table class="table">
                        <thead>
                            <tr class="text-uppercase">
                                <?php if ($shouldShowCountryRank) { ?>
                                    <th scope="col" class="text-center">Country<br>Rank</th>
                                <?php } else { ?>
                                    <th scope="col" class="text-center">Rank</th>
                                <?php } ?>
                                <th scope="col">User</th>
                                <th scope="col" class="text-center">Level</th>
                                <th scope="col" class="text-center">Legendary</th>
                                <th scope="col" class="text-center">Epic</th>
                                <th scope="col" class="text-center">Rare</th>
                                <th scope="col" class="text-center">Uncommon</th>
                                <th scope="col" class="text-center">Common</th>
                                <th scope="col" class="text-center">Points</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($rows as $row) { ?>
                                <tr id="<?= Html::escape($row->getRowId()); ?>"<?=
                                    $row->getRowCssClass() !== '' ? ' class="' . $row->getRowCssClass() . '"' : '';
                                ?>>
                                    <th scope="row" class="text-center align-middle">
                                        <?= $row->getRankCellHtml(); ?>
                                    </th>
                                    <td class="align-middle">
                                        <div class="hstack gap-3">
                                            <div>
                                                <a href="?<?= http_build_query($row->getAvatarQueryParameters()); ?>">
                                                    <img src="/img/avatar/<?= Html::escape($row->getAvatarUrl()); ?>"
                                                        alt="" height="50" width="50" />
                                                </a>
                                            </div>

                                            <div>
                                                <a class="link-underline link-underline-opacity-0
                                                    link-underline-opacity-100-hover"
                                                    href="<?=
                                                        Html::escape(PlayerUrlBuilder::playerPath($row->getOnlineId()));
                                                    ?>"><?= Html::escape($row->getOnlineId()); ?></a>
                                            </div>

                                            <div class="ms-auto">
                                                <a href="?<?= http_build_query($row->getCountryQueryParameters()); ?>">
                                                    <?php $countryName = Html::escape($row->getCountryName()); ?>
                                                    <img src="/img/country/<?=
                                                        Html::escape($row->getCountryCode());
                                                    ?>.svg"
                                                        alt="<?= $countryName; ?>" title="<?= $countryName; ?>"
                                                        height="50" width="50" style="border-radius: 50%;" />
                                                </a>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <img src="/img/star.svg" class="mb-1" alt="Level" title="Level" height="18" />
                                            <?= number_format($row->getLevel()); ?>
                                        <div class="progress" title="<?= $row->getProgress(); ?>%">
                                            <div class="progress-bar bg-primary" role="progressbar"
                                                style="width: <?= $row->getProgress(); ?>%"
                                                aria-valuenow="<?= $row->getProgress(); ?>" aria-valuemin="0"
                                                aria-valuemax="100"></div>
                                        </div>
                                    </td>
                                    <td class="text-center
                                        align-middle"><span class="trophy-legendary"><?=
                                            number_format($row->getLegendaryCount());
                                        ?></span></td>
                                    <td class="text-center
                                        align-middle"><span class="trophy-epic"><?=
                                            number_format($row->getEpicCount());
                                        ?></span></td>
                                    <td class="text-center
                                        align-middle"><span class="trophy-rare"><?=
                                            number_format($row->getRareCount());
                                        ?></span></td>
                                    <td class="text-center
                                        align-middle"><span class="trophy-uncommon"><?=
                                            number_format($row->getUncommonCount());
                                        ?></span></td>
                                    <td class="text-center
                                        align-middle"><span class="trophy-common"><?=
                                            number_format($row->getCommonCount());
                                        ?></span></td>
                                    <td class="text-center
                                        align-middle"><?= number_format($row->getRarityPoints()); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row mt-3">
        <div class="col-12">
            <p class="text-center">
                <?= $playerLeaderboardPage->getTotalPlayers() === 0
                    ? '0'
                    : $playerLeaderboardPage->getRangeStart(); ?>-<?= $playerLeaderboardPage->getRangeEnd(); ?> of
                    <?= number_format($playerLeaderboardPage->getTotalPlayers()); ?>
            </p>
        </div>
        <div class="col-12">
            <?= $paginationRenderer->render(
                $playerLeaderboardPage->getCurrentPage(),
                $playerLeaderboardPage->getLastPage(),
                static fn (int $pageNumber): array => $playerLeaderboardPage->getPageQueryParameters($pageNumber),
                'Leaderboard page navigation'
            ); ?>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
