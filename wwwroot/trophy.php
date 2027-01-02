<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\Image\Thumbnail;
use PSN100\PageMetaData;
use PSN100\PlayerTrophy;
use PSN100\RarityScale;
use PSN100\Trophy;
use PSN100\TrophyPlayer;
use PSN100\TrophyService;

/**
 * A trophy, and who has earned it.
 *
 * @var PDO $database
 * @var Trophy $trophy
 * @var TrophyPlayer|null $trophyPlayer whose trophy the page shows
 */

$playerOnlineId = $trophyPlayer?->onlineId;
$playerTrophy = $trophyPlayer === null ? new PlayerTrophy($trophy) : $trophyPlayer->trophy;
$warning = $trophy->status->warningMessage();
$achievers = new TrophyService($database)->getAchievers($trophy);

$title = "{$trophy->name} Trophy ~ PSN 100%";
$metaData = new PageMetaData(
    title: "{$trophy->name} Trophy",
    description: $trophy->detail,
    image: $trophy->getIconPath(),
    url: $trophy->getPath()
);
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
                                            src="<?= Html::escape(Thumbnail::getPath($trophy->getIconPath())); ?>"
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
                                            $rarityScale->getLabel();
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
            <?php foreach (['first' => 'First Achievers', 'latest' => 'Latest Achievers'] as $list => $heading) { ?>
                <div class="col-6">
                    <h4 class="text-center"><?= $heading; ?></h4>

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
                                foreach ($achievers[$list] as $index => $achiever) {
                                    $listedPlayer = $achiever->player;
                                    $onlineId = Html::escape($listedPlayer->onlineId);
                                    $isShownPlayer = $listedPlayer->accountId === $trophyPlayer?->accountId;
                                    ?>
                                    <tr<?= $isShownPlayer ? ' class="table-primary"' : ''; ?>>
                                        <th class="align-middle" scope="row"><?= $index + 1; ?></th>
                                        <td class="w-100">
                                            <div class="hstack gap-3">
                                                <img loading="lazy" alt="<?= $onlineId; ?>" height="60"
                                                    src="/thumbnail/avatar/<?=
                                                        Html::escape($listedPlayer->avatarUrl);
                                                    ?>">
                                                <a class="link-underline link-underline-opacity-0
                                                    link-underline-opacity-100-hover"
                                                    href="<?=
                                                        Html::escape($trophy->game->getPath($listedPlayer->onlineId));
                                                    ?>"><?= $onlineId; ?></a>
                                                <?= $listedPlayer->renderHiddenMark(); ?>
                                            </div>
                                        </td>
                                        <td class="align-middle text-center js-localized-date"
                                            style="white-space: nowrap;" data-line-break="1"
                                            data-timestamp="<?= Html::escape((string) $achiever->earnedDate); ?>"
                                            data-fallback="No Timestamp"></td>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
