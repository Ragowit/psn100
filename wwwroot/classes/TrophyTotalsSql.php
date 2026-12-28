<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Shared SQL expressions over the stored trophy totals: trophy_title (alias tt) holds what a title
 * has and trophy_title_player (alias ttp) what one player has earned of it. Both only count
 * obtainable trophies, so a player's counts can be summed from them without reading trophy_earned.
 */
final readonly class TrophyTotalsSql
{
    public const string EARNED = '(ttp.bronze + ttp.silver + ttp.gold + ttp.platinum)';

    /**
     * Compares before subtracting: the columns are unsigned, and MySQL rejects a negative difference.
     */
    public const string UNEARNED = '('
        . 'CASE WHEN tt.bronze > ttp.bronze THEN tt.bronze - ttp.bronze ELSE 0 END'
        . ' + CASE WHEN tt.silver > ttp.silver THEN tt.silver - ttp.silver ELSE 0 END'
        . ' + CASE WHEN tt.gold > ttp.gold THEN tt.gold - ttp.gold ELSE 0 END'
        . ' + CASE WHEN tt.platinum > ttp.platinum THEN tt.platinum - ttp.platinum ELSE 0 END'
        . ')';
}
