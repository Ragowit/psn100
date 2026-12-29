<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\TrophyNotFoundException;
use PSN100\TrophyPage;
use PSN100\TrophyPlayerNotFoundException;
use PSN100\TrophyRarityFormatter;
use PSN100\TrophyService;

if (!isset($trophyId)) {
    header("Location: /trophy/", true, 303);
    die();
}

$trophyService = new TrophyService($database);
$trophyRarityFormatter = new TrophyRarityFormatter();

try {
    $trophyPage = TrophyPage::create(
        $trophyService,
        $utility,
        $trophyRarityFormatter,
        (int) $trophyId,
        isset($player) ? (string) $player : null
    );
} catch (TrophyNotFoundException) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
} catch (TrophyPlayerNotFoundException $exception) {
    $slug = $utility->slugify($exception->getTrophyName());
    header("Location: /trophy/" . $exception->getTrophyId() . '-' . $slug, true, 303);
    die();
}

$trophy = $trophyPage->getTrophy();
$playerTrophy = $trophyPage->getPlayerTrophy();
$firstAchievers = $trophyPage->getFirstAchievers();
$latestAchievers = $trophyPage->getLatestAchievers();
$metaData = $trophyPage->getMetaData();
$title = $trophyPage->getPageTitle();
$metaRarity = $trophyPage->getMetaRarity();
$inGameRarity = $trophyPage->getInGameRarity();
$playerOnlineId = $trophyPage->getPlayerOnlineId();

require_once("header.php");
?>

<main class="container">
    <?php
    if ($trophy->isUnobtainable()) {
        ?>
        <div class="row">
            <div class="col-12">
                <div class="alert alert-warning" role="alert">
                    This trophy is unobtainable and not accounted for on any leaderboard.
                </div>
            </div>
        </div>
        <?php
    }
    ?>

    <div class="row">
        <div class="col-12">
            <div class="card rounded-4">
                <div class="d-flex justify-content-center align-items-center">
                    <img fetchpriority="high" class="card-img object-fit-cover rounded-4" style="height: 25rem;"
                        src="/img/title/<?= Html::escape($trophy->getGameIconPath()); ?>"
                        alt="<?= Html::escape($trophy->getGameName()); ?>"
                        title="<?= Html::escape($trophy->getGameName()); ?>" />
                    <div class="card-img-overlay d-flex align-items-end">
                        <div class="bg-body-tertiary p-3 rounded w-100">
                            <div class="row gy-3">
                                <div class="col-12 col-md-7 text-break">
                                    <div class="hstack gap-3">
                                        <div>
                                            <img fetchpriority="high"
                                                src="/img/trophy/<?= Html::escape($trophy->getTrophyIconPath()); ?>"
                                                alt="<?= Html::escape($trophy->getName()); ?>"
                                                title="<?= Html::escape($trophy->getName()); ?>" style="width: 5rem;" />
                                        </div>

                                        <div>
                                            <div class="vstack gap-1">
                                                <div class="d-flex flex-wrap flex-md-nowrap align-items-center
                                                    column-gap-3">
                                                    <div>
                                                        <b><?= Html::escape($trophy->getName()); ?></b>
                                                    </div>

                                                    <?php
                                                    if ($playerTrophy !== null && $playerTrophy->wasEarned()) {
                                                        $earnedDate = $playerTrophy->getEarnedDate();
                                                        ?>
                                                        <div>
                                                            <span
                                                                class="badge rounded-pill text-bg-success
                                                                    js-localized-date"
                                                                <?php if ($earnedDate !== null) { ?>
                                                                data-prefix="Earned "
                                                                data-timestamp="<?= Html::escape($earnedDate); ?>"
                                                                <?php } else { ?>
                                                                data-fallback="Earned"
                                                                <?php } ?>
                                                            ></span>
                                                        </div>
                                                        <?php
                                                    }
                                                    ?>
                                                </div>

                                                <div>
                                                    <?= $trophy->getDetail() |> Html::escape(...) |> nl2br(...); ?>
                                                    <?php
                                                    $progressTargetValue = $trophy->getProgressTargetValue();
                                                    if ($progressTargetValue !== null) {
                                                        $progress = $playerTrophy?->getProgress();
                                                        ?>
                                                        <br><b><?= Html::escape($progress ?? '0'); ?>/<?=
                                                            Html::escape($progressTargetValue);
                                                        ?></b>
                                                        <?php
                                                    }

                                                    $rewardName = $trophy->getRewardName();
                                                    $rewardImageUrl = $trophy->getRewardImageUrl();
                                                    if ($rewardName !== null && $rewardImageUrl !== null) {
                                                        ?>
                                                        <br>Reward:
                                                            <a href="/img/reward/<?=
                                                                Html::escape($rewardImageUrl);
                                                            ?>"><?= Html::escape($rewardName); ?></a>
                                                        <?php
                                                    }
                                                    ?>
                                                </div>

                                                <div>
                                                    <div class="hstack gap-1">
                                                        <?php
                                                        foreach ($trophy->getPlatforms() as $platform) {
                                                            echo '<span class="badge rounded-pill '
                                                                . 'text-bg-primary p-2">'
                                                                . Html::escape($platform) . '</span> ';
                                                        }
                                                        ?>

                                                        <a class="link-underline link-underline-opacity-0
                                                            link-underline-opacity-100-hover"
                                                            href="<?=
                                                                Html::escape($trophy->getGameLink(
                                                                    $utility,
                                                                    $playerOnlineId
                                                                ));
                                                                ?>"><?= Html::escape($trophy->getGameName()); ?></a>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-4 col-md-2 text-center align-self-center">
                                    <div class="small text-uppercase text-secondary">Rarity</div>
                                    <div>
                                        <?php if ($metaRarity->isUnobtainable()) { ?>
                                            <?= $metaRarity->getLabel(); ?>
                                        <?php } else { ?>
                                            <?= $metaRarity->renderSpan(); ?>
                                        <?php } ?>
                                    </div>
                                </div>

                                <div class="col-4 col-md-2 text-center align-self-center">
                                    <div class="small text-uppercase text-secondary">Difficulty</div>
                                    <div>
                                        <?php if ($inGameRarity->isUnobtainable()) { ?>
                                            <?= $inGameRarity->getLabel(); ?>
                                        <?php } else { ?>
                                            <?= $inGameRarity->renderSpan(); ?>
                                        <?php } ?>
                                    </div>
                                </div>

                                <div class="col-4 col-md-1 text-center align-self-center">
                                    <img src="<?= Html::escape($trophy->getType()->iconPath()); ?>"
                                        alt="<?= Html::escape($trophy->getType()->label()); ?>"
                                        title="<?= Html::escape($trophy->getType()->label()); ?>" height="50" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-body-tertiary p-3 rounded mt-3">
        <div class="row">
            <div class="col-6">
                <div class="row">
                    <div class="col-12 text-center">
                        <h4>First Achievers</h4>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="table-responsive-xxl">
                            <table class="table">
                                <thead>
                                    <tr class="text-uppercase">
                                        <th scope="col"></th>
                                        <th scope="col">User</th>
                                        <th scope="col" class="text-center">Date</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php
                                    $count = 0;

                                    foreach ($firstAchievers as $result) {
                                        ?>
                                        <tr<?=
                                            $result->matchesOnlineId($playerOnlineId) ? " class='table-primary'" : "";
                                        ?>>
                                            <th class="align-middle" scope="row">
                                                <?= ++$count; ?>
                                            </th>
                                            <td class="w-100">
                                                <div class="hstack gap-3">
                                                    <img src="/img/avatar/<?= Html::escape($result->getAvatarUrl()); ?>"
                                                        loading="lazy"
                                                        alt="<?= Html::escape($result->getOnlineId()); ?>"
                                                        height="60" />
                                                    <a class="link-underline link-underline-opacity-0
                                                        link-underline-opacity-100-hover"
                                                        href="/game/<?=
                                                            Html::escape($trophy->getGameSlug($utility));
                                                        ?>/<?= rawurlencode($result->getOnlineId()); ?>"><?=
                                                            Html::escape($result->getOnlineId());
?></a>
                                                    <?php
                                                    if ($result->hasHiddenTrophies()) {
                                                        echo " <span style='color: #9d9d9d; font-weight: "
                                                            . "bold;'>(H)</span>";
                                                    }
                                                    ?>
                                                </div>
                                            </td>
                                            <td class="align-middle text-center js-localized-date"
                                                style="white-space: nowrap;"
                                                data-timestamp="<?= Html::escape($result->getEarnedDate()); ?>"
                                                data-line-break="1">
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

            <div class="col-6">
                <div class="row">
                    <div class="col-12 text-center">
                        <h4>Latest Achievers</h4>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="table-responsive-xxl">
                            <table class="table">
                                <thead>
                                    <tr class="text-uppercase">
                                        <th scope="col"></th>
                                        <th scope="col">User</th>
                                        <th scope="col" class="text-center">Date</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php
                                    $count = 0;

                                    foreach ($latestAchievers as $result) {
                                        ?>
                                        <tr<?=
                                            $result->matchesOnlineId($playerOnlineId) ? " class='table-primary'" : "";
                                        ?>>
                                            <th class="align-middle" scope="row">
                                                <?= ++$count; ?>
                                            </th>
                                            <td class="w-100">
                                                <div class="hstack gap-3">
                                                    <img src="/img/avatar/<?= Html::escape($result->getAvatarUrl()); ?>"
                                                        loading="lazy"
                                                        alt="<?= Html::escape($result->getOnlineId()); ?>"
                                                        height="60" />
                                                    <a class="link-underline link-underline-opacity-0
                                                        link-underline-opacity-100-hover"
                                                        href="/game/<?=
                                                            Html::escape($trophy->getGameSlug($utility));
                                                        ?>/<?= rawurlencode($result->getOnlineId()); ?>"><?=
                                                            Html::escape($result->getOnlineId());
?></a>
                                                    <?php
                                                    if ($result->hasHiddenTrophies()) {
                                                        echo " <span style='color: #9d9d9d; font-weight: "
                                                            . "bold;'>(H)</span>";
                                                    }
                                                    ?>
                                                </div>
                                            </td>
                                            <td class="align-middle text-center js-localized-date"
                                                style="white-space: nowrap;"
                                                data-timestamp="<?= Html::escape($result->getEarnedDate()); ?>"
                                                data-line-break="1">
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
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
