<?php

declare(strict_types=1);

use PSN100\CountryFilterOptions;
use PSN100\CountryFilterRenderer;
use PSN100\CountryFilterRepository;
use PSN100\Html;
use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\LeaderboardPage;
use PSN100\Leaderboard\LeaderboardService;
use PSN100\PlayerCountryCode;
use PSN100\RouteName;

$leaderboard ??= Leaderboard::Trophy;
$leaderboardPage = new LeaderboardPage($leaderboard, new LeaderboardService($database), $_GET ?? []);
$filter = $leaderboardPage->getFilter();
$filterParameters = $filter->getFilterParameters();
$countryFilterOptions = CountryFilterOptions::fromCountryCodes(
    (new CountryFilterRepository($database))->findCountryCodes(),
    $filter->getCountry()
);

$title = "PSN {$leaderboard->name} Leaderboard ~ PSN 100%";
require_once("header.php");
?>

<main class="container">
    <div class="row">
        <div class="col-6">
            <h1>PSN <?= $leaderboard->name; ?> Leaderboard</h1>
        </div>
        <div class="col-6 d-flex justify-content-end">
            <div class="bg-body-tertiary p-3 rounded d-flex flex-wrap align-items-center gap-3">
                <?= (new CountryFilterRenderer())->render($countryFilterOptions, $filterParameters); ?>
                <div class="btn-group">
                    <?php foreach (Leaderboard::cases() as $choice) { ?>
                        <?php if ($choice === $leaderboard) { ?>
                            <a class="btn btn-primary active"
                                href="<?= $choice->getPath(); ?>"><?= $choice->name; ?></a>
                        <?php } else { ?>
                            <a class="btn btn-outline-primary"
                                href="<?= $choice->getPath(); ?>?<?= http_build_query($filterParameters); ?>"><?=
                                    $choice->name;
                                ?></a>
                        <?php } ?>
                    <?php } ?>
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
                                <th scope="col" class="text-center"><?=
                                    $filter->hasCountry() ? 'Country<br>Rank' : 'Rank';
                                ?></th>
                                <th scope="col">User</th>
                                <th scope="col" class="text-center">Level</th>
                                <?php foreach (array_keys($leaderboard->getTrophyColumns()) as $heading) { ?>
                                    <th scope="col" class="text-center"><?= $heading; ?></th>
                                <?php } ?>
                                <?php if ($leaderboard === Leaderboard::Trophy) { ?>
                                    <th scope="col" class="text-center">Trophies</th>
                                <?php } ?>
                                <th scope="col" class="text-center">Points</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php
                            foreach ($leaderboardPage->getRows() as $row) {
                                $rankChange = $row->rankChange;
                                $avatarQuery = http_build_query($filter->withAvatar($row->avatarUrl));
                                $countryQuery = http_build_query($filter->withCountry($row->country));
                                $countryName = Html::escape(PlayerCountryCode::getName($row->country));
                                ?>
                                <tr id="<?= Html::escape($row->onlineId); ?>"<?=
                                    $leaderboardPage->isHighlighted($row) ? ' class="table-primary"' : '';
                                ?>>
                                    <th scope="row" class="text-center align-middle">
                                        <div<?= $rankChange->isNew() ? '' : ' class="vstack"'; ?>>
                                            <?php if ($rankChange->isUp()) { ?>
                                                <span style="color: <?= $rankChange->getColor(); ?>; cursor: default;"
                                                    title="<?= $rankChange->getText(); ?>">&#9650;</span>
                                            <?php } ?>
                                            <?= $rankChange->isNew() ? $rankChange->getText() : $row->rank; ?>
                                            <?php if ($row->hasHiddenTrophies) { ?>
                                                <span style="color: #9d9d9d;">(H)</span>
                                            <?php } ?>
                                            <?php if ($rankChange->isDown()) { ?>
                                                <span style="color: <?= $rankChange->getColor(); ?>; cursor: default;"
                                                    title="<?= $rankChange->getText(); ?>">&#9660;</span>
                                            <?php } ?>
                                        </div>
                                    </th>
                                    <td class="align-middle">
                                        <div class="hstack gap-3">
                                            <div>
                                                <a href="?<?= $avatarQuery; ?>">
                                                    <img src="/img/avatar/<?= Html::escape($row->avatarUrl); ?>"
                                                        alt="" height="50" width="50" />
                                                </a>
                                            </div>

                                            <div>
                                                <a class="link-underline link-underline-opacity-0
                                                    link-underline-opacity-100-hover"
                                                    href="<?=
                                                        Html::escape(RouteName::Player->getPath($row->onlineId));
                                                    ?>"><?= Html::escape($row->onlineId); ?></a>
                                            </div>

                                            <div class="ms-auto">
                                                <a href="?<?= $countryQuery; ?>">
                                                    <img src="/img/country/<?= Html::escape($row->country); ?>.svg"
                                                        alt="<?= $countryName; ?>" title="<?= $countryName; ?>"
                                                        height="50" width="50" style="border-radius: 50%;" />
                                                </a>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <img src="/img/star.svg" class="mb-1" alt="Level" title="Level" height="18" />
                                            <?= number_format($row->level); ?>
                                        <div class="progress" title="<?= $row->progress; ?>%">
                                            <div class="progress-bar bg-primary" role="progressbar"
                                                style="width: <?= $row->progress; ?>%"
                                                aria-valuenow="<?= $row->progress; ?>" aria-valuemin="0"
                                                aria-valuemax="100"></div>
                                        </div>
                                    </td>
                                    <?php foreach ($row->trophies->render() as $trophies) { ?>
                                        <td class="text-center align-middle"><?= $trophies; ?></td>
                                    <?php } ?>
                                    <?php if ($leaderboard === Leaderboard::Trophy) { ?>
                                        <td class="text-center align-middle"><?=
                                            number_format($row->trophies->getTotal());
                                        ?></td>
                                    <?php } ?>
                                    <td class="text-center align-middle"><?= number_format($row->points); ?></td>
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

    <div class="mt-3">
        <?= $paginationRenderer->renderListFooter(
            $leaderboardPage->getPaginator(),
            $filterParameters,
            'Leaderboard page navigation'
        ); ?>
    </div>
</main>

<?php
require_once("footer.php");
?>
