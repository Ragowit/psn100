<?php

declare(strict_types=1);

namespace PSN100;

enum TrophyRarityName: string
{
    case None = 'NONE';
    case Common = 'COMMON';
    case Uncommon = 'UNCOMMON';
    case Rare = 'RARE';
    case Epic = 'EPIC';
    case Legendary = 'LEGENDARY';

    /**
     * Quote the enum value for safe embedding in SQL string literals.
     */
    #[\NoDiscard]
    public function toSqlLiteral(): string
    {
        return "'" . $this->value . "'";
    }
}
