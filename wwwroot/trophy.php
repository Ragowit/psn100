<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\RarityScale;
use PSN100\RouteName;
use PSN100\Slug;
use PSN100\TrophyNotFoundException;
use PSN100\TrophyPage;
use PSN100\TrophyPlayerNotFoundException;
use PSN100\TrophyService;

if (!isset($trophyId)) {
    header("Location: /trophy/", true, 303);
    die();
}

$trophyService = new TrophyService($database);

try {
    $trophyPage = TrophyPage::create(
        $trophyService,
        (int) $trophyId,
        isset($player) ? (string) $player : null
    );
} catch (TrophyNotFoundException) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
} catch (TrophyPlayerNotFoundException $exception) {
    $slug = Slug::create($exception->getTrophyId(), $exception->getTrophyName());
    header('Location: ' . RouteName::Trophy->getPath($slug), true, 303);
    die();
}

$trophy = $trophyPage->getTrophy();
$playerTrophy = $trophyPage->getPlayerTrophy();
$firstAchievers = $trophyPage->getFirstAchievers();
$latestAchievers = $trophyPage->getLatestAchievers();
$metaData = $trophyPage->getMetaData();
$title = $trophyPage->getPageTitle();
$warning = $trophy->status->warningMessage();
$playerOnlineId = $trophyPage->getPlayerOnlineId();

require_once("header.php");
?>

<main class="container">
    <?php if ($warning !== null) { ?>
        <div class="alert alert-warning" role="alert"><?= Html::escape($warning); ?></div>
    <?php } ?>

    <div class="row">
        <div class="col-12">
            <div class="card rounded-4">
                <div class="d-flex justify-content-center align-items-center">
                    <img fetchpriority="high" class="card-img object-fit-cover rounded-4" style="height: 25rem;"
                        src="<?= Html::escape($trophy->game->getIconPath()); ?>"
                        alt="<?= Html::escape($trophy->game->name); ?>"
                        title="<?= Html::escape($trophy->game->name); ?>">
                    <div class="card-img-overlay d-flex align-items-end">
                        <div class="bg-body-tertiary p-3 rounded w-100">
                            <div class="row gy-3">
                                <div class="col-12 col-md-7 text-break">
                                    <div class="hstack gap-3">
                                        <img fetchpriority="high"
                                            src="<?= Html::escape($trophy->getIconPath()); ?>"
                                            alt="<?= Html::escape($trophy->name); ?>"
                                            title="<?= Html::escape($trophy->name); ?>" style="width: 5rem;">

                                        <div>
                                            <div class="d-flex flex-wrap flex-md-nowrap align-items-center
                                                column-gap-3 mb-1">
                                                <div><b><?= Html::escape($trophy->name); ?></b></div>
                                                <div><?= $playerTrophy->renderEarnedBadge(); ?></div>
                                            </div>

                                            <div class="mb-1"><?= $playerTrophy->renderDetails(); ?></div>

                                            <div class="hstack gap-1">
                                                <?= $trophy->game->renderPlatforms(''); ?>

                                                <a class="link-underline link-underline-opacity-0
                                                    link-underline-opacity-100-hover"
                                                    href="<?= Html::escape($trophy->game->getPath($playerOnlineId)); ?>"
                                                    ><?= Html::escape($trophy->game->name); ?></a>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <?php foreach (RarityScale::cases() as $rarityScale) { ?>
                                    <div class="col-4 col-md-2 text-center align-self-center">
                                        <div class="small text-uppercase text-secondary"><?=
                                            $rarityScale->value;
                                        ?></div>
                                        <div><?= $trophy->renderRarity($rarityScale); ?></div>
                                    </div>
                                <?php } ?>

                                <div class="col-4 col-md-1 text-center align-self-center">
                                    <?= $trophy->type->renderIcon(50); ?>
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
                                                        href="<?=
                                                            $trophy->game->getPath($result->getOnlineId())
                                                                |> Html::escape(...);
                                                        ?>"><?= Html::escape($result->getOnlineId()); ?></a>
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
                                                        href="<?=
                                                            $trophy->game->getPath($result->getOnlineId())
                                                                |> Html::escape(...);
                                                        ?>"><?= Html::escape($result->getOnlineId()); ?></a>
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
