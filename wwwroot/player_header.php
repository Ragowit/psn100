<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\PlayerHeaderViewModel;

$playerHeaderViewModel = new PlayerHeaderViewModel($player, $playerSummary, $utility);
$alerts = $playerHeaderViewModel->getAlerts();
$trophyLeaderboardRanks = $playerHeaderViewModel->getTrophyLeaderboardRanks();
$rarityLeaderboardRanks = $playerHeaderViewModel->getRarityLeaderboardRanks();
$difficultyLeaderboardRanks = $playerHeaderViewModel->getDifficultyLeaderboardRanks();
?>

<div class="row">
    <?php foreach ($alerts as $alert) { ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert">
                <?= $alert; ?>
            </div>
        </div>
    <?php } ?>
</div>

<div class="row">
    <div class="col-12 mb-3">
        <div class="hstack gap-3 bg-body-tertiary p-3 rounded">
            <!-- Avatar -->
            <div class="flex-shrink-0">
                <img src="/img/avatar/<?= Html::escape((string) $player['avatar_url']); ?>" alt="" height="100"
                    width="100" />
            </div>

            <!-- Online ID and About Me -->
            <div class="text-break">
                <figure>
                    <blockquote class="blockquote">
                        <h1><?= Html::escape((string) $player['online_id']); ?></h1>
                    </blockquote>
                    <?php
                    $aboutMe = $playerHeaderViewModel->getAboutMe();
                    if ($aboutMe !== '') {
                        ?>
                        <figcaption class="blockquote-footer">
                            <?= $aboutMe; ?>
                        </figcaption>
                        <?php
                    }
                    ?>
                </figure>
            </div>

            <!-- Country -->
            <div class="ms-auto flex-shrink-0">
                <?php $countryName = Html::escape($playerHeaderViewModel->getCountryName()); ?>
                <img src="/img/country/<?= Html::escape($playerHeaderViewModel->getCountryCode()); ?>.svg"
                    alt="<?= $countryName; ?>" title="<?= $countryName; ?>" height="50" width="50"
                    style="border-radius: 50%;" />
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12 col-lg-4 mb-3">
        <div class="gap-1 bg-body-tertiary p-3 rounded">
            <div class="vstack">
                <?php
                if (!$playerHeaderViewModel->canShowPlayerStats()) {
                    echo "N/A";
                } else {
                    ?>
                    <div class="text-center">
                    <!--  Level -->
                        <img src="/img/star.svg" class="mb-1" alt="Level" title="Level" height="18" />
                            <?= $player["level"]; ?>
                    </div>

                    <div>
                        <!-- Progress -->
                        <div class="progress" title="<?= $player["progress"]; ?>%">
                            <div class="progress-bar bg-primary" role="progressbar"
                                style="width: <?= $player["progress"]; ?>%" aria-valuenow="<?= $player["progress"]; ?>"
                                aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                    </div>

                    <div class="text-center">
                        <!-- Total Trophies -->
                        <?php $totalTrophies = $playerHeaderViewModel->getTotalTrophies(); ?>
                        <?= number_format($totalTrophies); ?> Trophies
                    </div>
                    <?php
                }
                ?>
            </div>

            <div class="text-center text-secondary">
                <small>Last Updated: <span
                    class="js-localized-date"
                    <?php if ($playerHeaderViewModel->hasLastUpdatedDate()) { ?>
                    data-timestamp="<?= Html::escape($playerHeaderViewModel->getLastUpdatedDate()); ?>"
                    <?php } ?>
                ></span></small>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-2 mb-3">
        <div class="bg-body-tertiary p-3 rounded text-center h-100 d-flex flex-column justify-content-center">
            Games
            <hr class="m-2">
            <?php
            if (!$playerHeaderViewModel->canShowPlayerStats()) {
                echo "N/A";
            } else {
                ?>
                <h2><?= number_format($playerHeaderViewModel->getNumberOfGames()); ?></h2>
                <?php
            }
            ?>
        </div>
    </div>

    <div class="col-6 col-lg-2 mb-3">
        <div class="bg-body-tertiary p-3 rounded text-center h-100 d-flex flex-column justify-content-center">
            100% Completion
            <hr class="m-2">
            <?php
            if (!$playerHeaderViewModel->canShowPlayerStats()) {
                echo "N/A";
            } else {
                ?>
                <h2><?= number_format($playerHeaderViewModel->getNumberOfCompletedGames()); ?></h2>
                <?php
            }
            ?>
        </div>
    </div>

    <div class="col-6 col-lg-2 mb-3">
        <div class="bg-body-tertiary p-3 rounded text-center h-100 d-flex flex-column justify-content-center">
            Average Progress
            <hr class="m-2">
            <?php
            if (!$playerHeaderViewModel->canShowPlayerStats()) {
                echo "N/A";
            } else {
                ?>
                <h2><?= number_format($playerHeaderViewModel->getAverageProgress() ?? 0.0, 2); ?>%</h2>
                <?php
            }
            ?>
        </div>
    </div>

    <div class="col-6 col-lg-2 mb-3">
        <div class="bg-body-tertiary p-3 rounded text-center h-100 d-flex flex-column justify-content-center">
            Unearned Trophies
            <hr class="m-2">
            <?php
            if (!$playerHeaderViewModel->canShowPlayerStats()) {
                echo "N/A";
            } else {
                ?>
                <h2><?= number_format($playerHeaderViewModel->getUnearnedTrophies()); ?></h2>
                <?php
            }
            ?>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12 col-lg-4 mb-3">
        <div class="vstack gap-3 text-center h-100">
            <!-- Main Leaderboard -->
            <div class="bg-body-tertiary p-3 rounded w-100 h-100">
                <div class="vstack">
                    <div>
                        Trophy Leaderboard
                    </div>

                    <div class="text-center bg-dark-subtle p-1 rounded">
                        <?php
                        if (!$playerHeaderViewModel->canShowPlayerStats()) {
                            echo "N/A";
                        } else {
                            ?>
                            <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                                <span class="trophy-platinum"><?= number_format($player["platinum"]); ?></span> &bull;
                                <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                                <span class="trophy-gold"><?= number_format($player["gold"]); ?></span> &bull;
                                <img src="/img/trophy-silver.svg" alt="Silver" height="18">
                                <span class="trophy-silver"><?= number_format($player["silver"]); ?></span> &bull;
                                <img src="/img/trophy-bronze.svg" alt="Bronze" height="18">
                                <span class="trophy-bronze"><?= number_format($player["bronze"]); ?></span>
                            <?php
                        }
                        ?>
                    </div>

                    <div>
                        <hr class="m-2">
                    </div>

                    <div class="hstack gap-3">
                        <?php foreach ($trophyLeaderboardRanks as $index => $rank) { ?>
                            <?php if ($index > 0) { ?>
                                <div class="vr"></div>
                            <?php } ?>

                            <div class="w-50">
                                <?= Html::escape($rank->getLabel()); ?><br>
                                <?php if ($rank->isAvailable()) { ?>
                                    <h3>
                                        <?php $rankUrl = $rank->getUrl(); ?>
                                        <?php if ($rankUrl !== null) { ?>
                                            <a class="link-underline link-underline-opacity-0
                                                link-underline-opacity-100-hover"
                                                href="<?= Html::escape($rankUrl); ?>"><?= $rank->getRank(); ?></a>
                                        <?php } else { ?>
                                            <?= $rank->getRank(); ?>
                                        <?php } ?>
                                        <?php $change = $rank->getChange(); ?>
                                        <?php if ($change !== null && $change->shouldDisplay()) { ?>
                                            <?php $displayText = $change->getDisplayText(); ?>
                                            <?php if ($change->isNew()) { ?>
                                                <span class="fs-6"><?= Html::escape($displayText); ?></span>
                                            <?php } else { ?>
                                                <?php $color = $change->getColor(); ?>
                                                <span class="fs-6"<?php if ($color !== null) {
                                                    ?> style="color: <?= Html::escape($color); ?>;"<?php
                                                                  } ?>>
                                                    <?= Html::escape($displayText); ?>
                                                </span>
                                            <?php } ?>
                                        <?php } ?>
                                    </h3>
                                <?php } else { ?>
                                    <h3>N/A</h3>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4 mb-3">
        <div class="vstack gap-3 text-center h-100">
            <!-- Rarity Leaderboard -->
            <div class="bg-body-tertiary p-3 rounded w-100 h-100">
                <div class="vstack">
                    <div>
                        Rarity Leaderboard
                    </div>

                    <div class="text-center bg-dark-subtle p1 rounded">
                        <?php
                        if (!$playerHeaderViewModel->canShowPlayerStats()) {
                            echo "N/A";
                        } else {
                            ?>
                            <span class="trophy-legendary"
                                title="Legendary"><?= number_format($player["legendary"]); ?></span> &bull;
                                <span class="trophy-epic" title="Epic"><?= number_format($player["epic"]); ?></span>
                                &bull; <span class="trophy-rare"
                                title="Rare"><?= number_format($player["rare"]); ?></span> &bull;
                                <span class="trophy-uncommon"
                                title="Uncommon"><?= number_format($player["uncommon"]); ?></span> &bull;
                                <span class="trophy-common"
                                title="Common"><?= number_format($player["common"]); ?></span>
                            <?php
                        }
                        ?>
                    </div>

                    <div>
                        <hr class="m-2">
                    </div>

                    <div class="hstack gap-3">
                        <?php foreach ($rarityLeaderboardRanks as $index => $rank) { ?>
                            <?php if ($index > 0) { ?>
                                <div class="vr"></div>
                            <?php } ?>

                            <div class="w-50">
                                <?= Html::escape($rank->getLabel()); ?><br>
                                <?php if ($rank->isAvailable()) { ?>
                                    <h3>
                                        <?php $rankUrl = $rank->getUrl(); ?>
                                        <?php if ($rankUrl !== null) { ?>
                                            <a class="link-underline link-underline-opacity-0
                                                link-underline-opacity-100-hover"
                                                href="<?= Html::escape($rankUrl); ?>"><?= $rank->getRank(); ?></a>
                                        <?php } else { ?>
                                            <?= $rank->getRank(); ?>
                                        <?php } ?>
                                        <?php $change = $rank->getChange(); ?>
                                        <?php if ($change !== null && $change->shouldDisplay()) { ?>
                                            <?php $displayText = $change->getDisplayText(); ?>
                                            <?php if ($change->isNew()) { ?>
                                                <span class="fs-6"><?= Html::escape($displayText); ?></span>
                                            <?php } else { ?>
                                                <?php $color = $change->getColor(); ?>
                                                <span class="fs-6"<?php if ($color !== null) {
                                                    ?> style="color: <?= Html::escape($color); ?>;"<?php
                                                                  } ?>>
                                                    <?= Html::escape($displayText); ?>
                                                </span>
                                            <?php } ?>
                                        <?php } ?>
                                    </h3>
                                <?php } else { ?>
                                    <h3>N/A</h3>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4 mb-3">
        <div class="vstack gap-3 text-center h-100">
            <!-- Difficulty Leaderboard -->
            <div class="bg-body-tertiary p-3 rounded w-100 h-100">
                <div class="vstack">
                    <div>
                        Difficulty Leaderboard
                    </div>

                    <div class="text-center bg-dark-subtle p-1 rounded">
                        <?php
                        if (!$playerHeaderViewModel->canShowPlayerStats()) {
                            echo "N/A";
                        } else {
                            ?>
                            <span class="trophy-legendary"
                                title="Legendary"><?= number_format($player["in_game_legendary"] ?? 0); ?></span> &bull;
                                <span class="trophy-epic"
                                title="Epic"><?= number_format($player["in_game_epic"] ?? 0); ?></span> &bull;
                                <span class="trophy-rare"
                                title="Rare"><?= number_format($player["in_game_rare"] ?? 0); ?></span> &bull;
                                <span class="trophy-uncommon"
                                title="Uncommon"><?= number_format($player["in_game_uncommon"] ?? 0); ?></span> &bull;
                                <span class="trophy-common"
                                title="Common"><?= number_format($player["in_game_common"] ?? 0); ?></span>
                            <?php
                        }
                        ?>
                    </div>

                    <div>
                        <hr class="m-2">
                    </div>

                    <div class="hstack gap-3">
                        <?php foreach ($difficultyLeaderboardRanks as $index => $rank) { ?>
                            <?php if ($index > 0) { ?>
                                <div class="vr"></div>
                            <?php } ?>

                            <div class="w-50">
                                <?= Html::escape($rank->getLabel()); ?><br>
                                <?php if ($rank->isAvailable()) { ?>
                                    <h3>
                                        <?php $rankUrl = $rank->getUrl(); ?>
                                        <?php if ($rankUrl !== null) { ?>
                                            <a class="link-underline link-underline-opacity-0
                                                link-underline-opacity-100-hover"
                                                href="<?= Html::escape($rankUrl); ?>"><?= $rank->getRank(); ?></a>
                                        <?php } else { ?>
                                            <?= $rank->getRank(); ?>
                                        <?php } ?>
                                        <?php $change = $rank->getChange(); ?>
                                        <?php if ($change !== null && $change->shouldDisplay()) { ?>
                                            <?php $displayText = $change->getDisplayText(); ?>
                                            <?php if ($change->isNew()) { ?>
                                                <span class="fs-6"><?= Html::escape($displayText); ?></span>
                                            <?php } else { ?>
                                                <?php $color = $change->getColor(); ?>
                                                <span class="fs-6"<?php if ($color !== null) {
                                                    ?> style="color: <?= Html::escape($color); ?>;"<?php
                                                                  } ?>>
                                                    <?= Html::escape($displayText); ?>
                                                </span>
                                            <?php } ?>
                                        <?php } ?>
                                    </h3>
                                <?php } else { ?>
                                    <h3>N/A</h3>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
