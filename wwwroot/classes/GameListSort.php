<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The orders of the list of games.
 */
enum GameListSort: string implements ListSort
{
    case Added = 'added';
    case Search = 'search';
    case Completion = 'completion';
    case Name = 'name';
    case Owners = 'owners';
    case Difficulty = 'difficulty';
    case Rarity = 'rarity';
    case ReleaseNewest = 'release';
    case ReleaseOldest = 'release-oldest';

    #[\Override]
    public function getLabel(): string
    {
        return match ($this) {
            self::Added => 'Added to Site',
            self::Search => 'Best Match',
            self::Completion => 'Completion Rate',
            self::Name => 'Name',
            self::Owners => 'Owners',
            self::Difficulty => 'Points (Difficulty)',
            self::Rarity => 'Points (Rarity)',
            self::ReleaseNewest => 'Release (Newest)',
            self::ReleaseOldest => 'Release (Oldest)',
        };
    }

    public function isByRelease(): bool
    {
        return $this === self::ReleaseNewest || $this === self::ReleaseOldest;
    }
}
