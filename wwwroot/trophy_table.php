<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\Image\Thumbnail;
use PSN100\PlayerTrophy;
use PSN100\RarityScale;

/**
 * Trophies from different games.
 *
 * @var list<PlayerTrophy> $trophies
 * @var ?string $playerOnlineId whose trophies they are
 * @var non-empty-list<RarityScale> $rarityScales a column each
 * @var ?string $notice why there is nothing to show, as HTML
 */

$linkClass = 'link-underline link-underline-opacity-0 link-underline-opacity-100-hover';
?>
<div class="table-responsive-xxl">
    <table class="table">
        <thead>
            <tr class="text-uppercase">
                <th scope="col" class="text-center">Game</th>
                <th scope="col">Trophy</th>
                <th scope="col" class="text-center">Platform</th>
                <?php foreach ($rarityScales as $rarityScale) { ?>
                    <th scope="col" class="text-center"><?= $rarityScale->getLabel(); ?></th>
                <?php } ?>
                <th scope="col" class="text-center">Type</th>
            </tr>
        </thead>

        <tbody>
            <?php if ($notice !== null) { ?>
                <tr>
                    <td colspan="<?= 4 + count($rarityScales); ?>" class="text-center">
                        <h3><?= $notice; ?></h3>
                    </td>
                </tr>
            <?php } ?>

            <?php
            foreach ($trophies as $playerTrophy) {
                $trophy = $playerTrophy->trophy;
                $gameName = Html::escape($trophy->game->name);
                $trophyName = Html::escape($trophy->name);
                $trophyPath = Html::escape($trophy->getPath($playerOnlineId));
                ?>
                <tr<?= $trophy->isCounted() ? '' : ' class="table-warning"'; ?>>
                    <td class="text-center align-middle">
                        <a href="<?= Html::escape($trophy->game->getPath($playerOnlineId)); ?>">
                            <img src="<?= Html::escape(Thumbnail::getPath($trophy->game->getIconPath())); ?>"
                                loading="lazy" alt="<?= $gameName; ?>" title="<?= $gameName; ?>"
                                style="width: 10rem; aspect-ratio: auto <?= $trophy->game->getIconRatio(); ?>;">
                        </a>
                    </td>
                    <td class="align-middle">
                        <div class="hstack gap-3">
                            <a href="<?= $trophyPath; ?>">
                                <img src="<?= Html::escape(Thumbnail::getPath($trophy->getIconPath())); ?>"
                                    loading="lazy" alt="<?= $trophyName; ?>" title="<?= $trophyName; ?>"
                                    style="width: 5rem; aspect-ratio: auto 1;">
                            </a>

                            <div>
                                <a class="<?= $linkClass; ?>" href="<?= $trophyPath; ?>"><b><?= $trophyName; ?></b></a>
                                <div><?= $playerTrophy->renderDetails(); ?></div>
                                <div><?= $playerTrophy->renderEarnedBadge(); ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="text-center align-middle">
                        <div class="vstack gap-1"><?= $trophy->game->renderPlatforms(''); ?></div>
                    </td>
                    <?php foreach ($rarityScales as $rarityScale) { ?>
                        <td class="text-center align-middle"><?= $trophy->renderRarity($rarityScale); ?></td>
                    <?php } ?>
                    <td class="text-center align-middle"><?= $trophy->type->renderIcon(50); ?></td>
                </tr>
                <?php
            }
            ?>
        </tbody>
    </table>
</div>
