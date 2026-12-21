<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Loading hints for the images in a grid of game cards. The first images are likely the largest
 * thing on the screen (LCP), so they go first; the rest wait until the visitor scrolls near them.
 */
enum GameCardImageLoading: string
{
    /** One full row in the widest layout (col-xl-3). */
    public const int PRIORITIZED_IMAGES = 4;

    case Prioritized = 'fetchpriority="high"';
    case Lazy = 'loading="lazy"';

    /**
     * @param int $index zero-based position in the grid
     */
    #[\NoDiscard]
    public static function forIndex(int $index): self
    {
        return $index < self::PRIORITIZED_IMAGES ? self::Prioritized : self::Lazy;
    }
}
