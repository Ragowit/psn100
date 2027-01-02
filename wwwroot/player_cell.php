<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\ListedPlayer;
use PSN100\PlayerCountryCode;
use PSN100\PlayerListFilter;

/**
 * A player in a list. The avatar and the flag lead to the players in the list who have the same one.
 *
 * @var ListedPlayer $listedPlayer
 * @var string $playerPath where the name leads
 * @var string $playerMark what to show after the name, as HTML
 * @var PlayerListFilter $filter
 */

$avatarQuery = http_build_query($filter->withAvatar($listedPlayer->avatarUrl));
$countryQuery = http_build_query($filter->withCountry($listedPlayer->country));
$countryName = Html::escape(PlayerCountryCode::getName($listedPlayer->country));
?>
<div class="hstack gap-3">
    <div>
        <a href="?<?= Html::escape($avatarQuery); ?>" aria-label="Players with this avatar">
            <img src="/thumbnail/avatar/<?= Html::escape($listedPlayer->avatarUrl); ?>" loading="lazy" alt=""
                height="50" width="50">
        </a>
    </div>

    <div>
        <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
            href="<?= Html::escape($playerPath); ?>"><?= Html::escape($listedPlayer->onlineId); ?></a>
        <?= $playerMark; ?>
    </div>

    <div class="ms-auto">
        <a href="?<?= Html::escape($countryQuery); ?>">
            <img src="/img/country/<?= Html::escape($listedPlayer->country); ?>.svg" loading="lazy"
                alt="<?= $countryName; ?>" title="<?= $countryName; ?>" height="50" width="50"
                style="border-radius: 50%;">
        </a>
    </div>
</div>
