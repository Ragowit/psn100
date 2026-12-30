<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The orders of a player's list of games.
 */
enum PlayerGamesSort: string implements ListSort
{
    case Search = 'search';
    case Date = 'date';
    case Difficulty = 'difficulty';
    case MaxDifficulty = 'max-difficulty';
    case MaxRarity = 'max-rarity';
    case Name = 'name';
    case Rarity = 'rarity';

    #[\Override]
    public function getLabel(): string
    {
        return match ($this) {
            self::Search => 'Best Match',
            self::Date => 'Date',
            self::Difficulty => 'Difficulty',
            self::MaxDifficulty => 'Max Difficulty',
            self::MaxRarity => 'Max Rarity',
            self::Name => 'Name',
            self::Rarity => 'Rarity',
        };
    }
}
