<?php

declare(strict_types=1);

namespace PSN100\Image;

use PSN100\Platform;

/**
 * Kinds of PSN artwork that are cached under public_html/img/<type>/.
 *
 * Each type has its own directory, so image identity is always scoped to a type.
 */
enum PsnImageType: string
{
    case Title = 'title';
    case Group = 'group';
    case Trophy = 'trophy';
    case Reward = 'reward';

    /**
     * Stored instead of a file name when there is no picture.
     */
    public const string NO_FILE = '.png';

    /**
     * Derives the type from a storage directory such as "/home/psn100/public_html/img/trophy/".
     */
    public static function fromDirectory(string $directory): ?self
    {
        return self::tryFrom(basename(rtrim($directory, '/\\')));
    }

    /**
     * The address of a picture, or of a placeholder when there is none.
     *
     * @param string $platforms the game's platforms, which decide what the placeholder looks like
     */
    #[\NoDiscard]
    public function getPath(string $fileName, string $platforms): string
    {
        return match (true) {
            $fileName !== '' && $fileName !== self::NO_FILE => "/img/{$this->value}/{$fileName}",
            Platform::usesPlayStation5Assets($platforms) => '/img/missing-ps5-game-and-trophy.png',
            $this === self::Trophy => '/img/missing-ps4-trophy.png',
            default => '/img/missing-ps4-game.png',
        };
    }
}
