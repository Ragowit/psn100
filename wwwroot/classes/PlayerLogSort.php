<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The orders of a player's trophies.
 */
enum PlayerLogSort: string implements ListSort
{
    case Date = 'date';
    case Difficulty = 'difficulty';
    case Rarity = 'rarity';

    #[\Override]
    public function getLabel(): string
    {
        return $this->name;
    }
}
