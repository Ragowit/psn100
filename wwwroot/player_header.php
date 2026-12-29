<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\LeaderboardTrophies;
use PSN100\PlayerHeaderViewModel;

$playerHeaderViewModel = new PlayerHeaderViewModel($player, $playerSummary, $utility);
$alerts = $playerHeaderViewModel->getAlerts();
?>

<div class="row">
    <?php foreach ($alerts as $alert) { ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert">
                <?= $alert; ?>
            </div>
        </div>
        <?php
    }
    ?>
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
    <?php
    foreach (Leaderboard::cases() as $leaderboard) {
        $worldRank = $playerHeaderViewModel->getWorldRank($leaderboard);
        $countryRank = $playerHeaderViewModel->getCountryRank($leaderboard);
        ?>
        <div class="col-12 col-lg-4 mb-3">
            <div class="vstack gap-3 text-center h-100">
                <div class="bg-body-tertiary p-3 rounded w-100 h-100">
                    <div class="vstack">
                        <div>
                            <?= $leaderboard->name; ?> Leaderboard
                        </div>

                        <div class="text-center bg-dark-subtle p-1 rounded">
                            <?= $playerHeaderViewModel->canShowPlayerStats()
                                ? implode(' &bull; ', LeaderboardTrophies::fromPlayer($leaderboard, $player)->render())
                                : 'N/A'; ?>
                        </div>

                        <div>
                            <hr class="m-2">
                        </div>

                        <div class="hstack gap-3">
                            <div class="w-50">
                                World Rank<br>
                                <h3><?= $worldRank?->render() ?? 'N/A'; ?></h3>
                            </div>

                            <div class="vr"></div>

                            <div class="w-50">
                                Country Rank<br>
                                <h3><?= $countryRank?->render() ?? 'N/A'; ?></h3>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    ?>
</div>
