<?php

declare(strict_types=1);

namespace PSN100\Image;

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
     * Derives the type from a storage directory such as "/home/psn100/public_html/img/trophy/".
     */
    public static function fromDirectory(string $directory): ?self
    {
        return self::tryFrom(basename(rtrim($directory, '/\\')));
    }
}
