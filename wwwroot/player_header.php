<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\Player;
use PSN100\PlayerCountryCode;
use PSN100\PlayerNotices;
use PSN100\PlayerSummary;

/**
 * What every page of a player starts with.
 *
 * @var Player $player
 * @var ?PlayerSummary $playerSummary null for the players whose numbers the pages don't show
 */

$countryName = Html::escape(PlayerCountryCode::getName($player->country));
$summaryBoxes = $playerSummary === null
    ? array_fill_keys(['Games', '100% Completion', 'Average Progress', 'Unearned Trophies'], null)
    : [
        'Games' => number_format($playerSummary->games),
        '100% Completion' => number_format($playerSummary->completedGames),
        'Average Progress' => number_format($playerSummary->averageProgress, 2) . '%',
        'Unearned Trophies' => number_format($playerSummary->unearnedTrophies),
    ];
?>

<div class="row">
    <?php foreach (PlayerNotices::getAlerts($player) as $alert) { ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert"><?= $alert; ?></div>
        </div>
    <?php } ?>
</div>

<div class="row">
    <div class="col-12 mb-3">
        <div class="hstack gap-3 bg-body-tertiary p-3 rounded">
            <!-- Avatar -->
            <div class="flex-shrink-0">
                <img src="/thumbnail/avatar/<?= Html::escape($player->avatarUrl); ?>" alt="" height="100" width="100">
            </div>

            <!-- Online ID and About Me -->
            <div class="text-break">
                <figure>
                    <blockquote class="blockquote">
                        <h1><?= Html::escape($player->onlineId); ?></h1>
                    </blockquote>
                    <?php if ($player->aboutMe !== '') { ?>
                        <figcaption class="blockquote-footer"><?= Html::escape($player->aboutMe); ?></figcaption>
                    <?php } ?>
                </figure>
            </div>

            <!-- Country -->
            <div class="ms-auto flex-shrink-0">
                <img src="/img/country/<?= Html::escape($player->country); ?>.svg"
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
                <?php if ($playerSummary === null) { ?>
                    N/A
                <?php } else { ?>
                    <div class="text-center">
                        <img src="/img/star.svg" class="mb-1" alt="Level" title="Level" height="18" />
                        <?= $player->level; ?>
                    </div>

                    <div>
                        <div class="progress" title="<?= $player->progress; ?>%">
                            <div class="progress-bar bg-primary" role="progressbar"
                                style="width: <?= $player->progress; ?>%" aria-valuenow="<?= $player->progress; ?>"
                                aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                    </div>

                    <div class="text-center"><?= number_format($player->trophies->getTotal()); ?> Trophies</div>
                <?php } ?>
            </div>

            <div class="text-center text-secondary">
                <small>Last Updated: <span
                    class="js-localized-date"
                    <?php if ($player->lastUpdatedDate !== null) { ?>
                        data-timestamp="<?= Html::escape($player->lastUpdatedDate); ?>"
                    <?php } ?>
                ></span></small>
            </div>
        </div>
    </div>

    <?php foreach ($summaryBoxes as $label => $number) { ?>
        <div class="col-6 col-lg-2 mb-3">
            <div class="bg-body-tertiary p-3 rounded text-center h-100 d-flex flex-column justify-content-center">
                <?= $label; ?>
                <hr class="m-2">
                <?= $number === null ? 'N/A' : "<h2>{$number}</h2>"; ?>
            </div>
        </div>
    <?php } ?>
</div>

<div class="row">
    <?php foreach ($player->standings as $standing) { ?>
        <div class="col-12 col-lg-4 mb-3">
            <div class="vstack gap-3 text-center h-100">
                <div class="bg-body-tertiary p-3 rounded w-100 h-100">
                    <div class="vstack">
                        <div><?= $standing->leaderboard->name; ?> Leaderboard</div>

                        <div class="text-center bg-dark-subtle p-1 rounded">
                            <?= $playerSummary === null
                                ? 'N/A'
                                : implode(' &bull; ', $standing->trophies->render()); ?>
                        </div>

                        <div>
                            <hr class="m-2">
                        </div>

                        <div class="hstack gap-3">
                            <div class="w-50">
                                World Rank<br>
                                <h3><?= $standing->worldRank?->render() ?? 'N/A'; ?></h3>
                            </div>

                            <div class="vr"></div>

                            <div class="w-50">
                                Country Rank<br>
                                <h3><?= $standing->countryRank?->render() ?? 'N/A'; ?></h3>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php } ?>
</div>
