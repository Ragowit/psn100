<?php

declare(strict_types=1);

use PSN100\GameCardPicture;
use PSN100\GameListItem;
use PSN100\Html;

/**
 * The upper part of a game's card, the same in the list of games and among a player's random games.
 *
 * @var GameListItem $item
 * @var int $index position in the list, from 0
 * @var string|null $playerOnlineId whose trophies the link leads to
 */

$game = $item->game;
$gamePath = $game->getPath($playerOnlineId);
?>
<?= GameCardPicture::render($game, $gamePath, $game->getIconPath(), $game->name, $index); ?>

<div>
    <?= number_format($item->owners); ?> <?= $item->owners === 1 ? 'owner' : 'owners'; ?> (<?= $item->difficulty; ?>%)
</div>

<div class="text-center">
    <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover"
        href="<?= Html::escape($gamePath); ?>"><?= Html::escape($game->name); ?></a>
</div>

<div>
    <hr class="m-0">
</div>

<div><?= $item->trophies->render(); ?></div>
