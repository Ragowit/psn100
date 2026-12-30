<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\Player;
use PSN100\PlayerNavigationRenderer;
use PSN100\PlayerPage;

/**
 * The first two of the three columns below the header of a player's page.
 *
 * @var Player $player
 * @var PlayerPage $playerPage the page that is shown
 */
?>
<div class="col-12 col-lg-3">
    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover text-danger"
        href="<?= Html::escape(PlayerPage::Report->getPath($player->onlineId)); ?>">Report Player</a>
</div>

<div class="col-12 col-lg-6 mb-3 text-center">
    <?= new PlayerNavigationRenderer()->render($playerPage, $player->onlineId); ?>
</div>
