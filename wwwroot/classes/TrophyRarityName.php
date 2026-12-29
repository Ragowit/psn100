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

    public function label(): string
    {
        return $this->value |> strtolower(...) |> ucfirst(...);
    }

    /**
     * The class with the color of the name.
     */
    public function cssClass(): string
    {
        return 'trophy-' . strtolower($this->value);
    }

    /**
     * Quote the enum value for safe embedding in SQL string literals.
     */
    #[\NoDiscard]
    public function toSqlLiteral(): string
    {
        return "'" . $this->value . "'";
    }
}
