<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\Game;

/**
 * The picture on the card of a game or a DLC. It links there, and has the platforms on top.
 */
final readonly class GameCardPicture
{
    /**
     * One full row of cards in the widest layout (col-xl-3).
     */
    public const int PRIORITIZED = 4;

    /**
     * @param ?int $index position in a long list, from 0. The first pictures are likely the largest thing on the
     *     screen (LCP), so they go first. The rest wait until the visitor scrolls near them.
     */
    #[\NoDiscard]
    public static function render(Game $game, string $path, string $iconPath, string $name, ?int $index = null): string
    {
        return sprintf(
            <<<'HTML'
            <div class="card">
                <div class="d-flex justify-content-center align-items-center" style="min-height: 11.5rem;">
                    <a href="%s">
                        <img %s class="card-img object-fit-scale" style="height: 11.5rem;" src="%s" alt="%s">
                        <div class="card-img-overlay d-flex align-items-end p-2">%s</div>
                    </a>
                </div>
            </div>
            HTML,
            Html::escape($path),
            match (true) {
                $index === null => '',
                $index < self::PRIORITIZED => 'fetchpriority="high"',
                default => 'loading="lazy"',
            },
            Html::escape($iconPath),
            Html::escape($name),
            $game->renderPlatforms()
        );
    }
}
