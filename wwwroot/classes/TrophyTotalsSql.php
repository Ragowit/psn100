<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Shared SQL expressions over the stored trophy totals. Alias tt holds what there is to earn
 * (trophy_title, or trophy_group for one group) and alias ttp what one player has earned of it
 * (trophy_title_player). Both only count obtainable trophies, so a player's counts can be summed
 * from them without reading trophy_earned.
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

    /**
     * The player's share of the points in percent, rounded down. A platinum gives no points here, but
     * holds the progress at 99 until it is earned. The first point gives at least 1 percent, and
     * nothing to earn counts as completed.
     */
    public const string PROGRESS = '(CASE'
        . ' WHEN ' . self::POINTS . ' = 0 THEN 100'
        . ' WHEN ' . self::EARNED_POINTS . ' >= ' . self::POINTS
        . ' THEN CASE WHEN ttp.platinum < tt.platinum THEN 99 ELSE 100 END'
        . ' WHEN ' . self::EARNED_POINTS . ' = 0 THEN 0'
        . ' WHEN ' . self::EARNED_POINTS . ' * 100 < ' . self::POINTS . ' THEN 1'
        . ' ELSE FLOOR(' . self::EARNED_POINTS . ' * 100 / ' . self::POINTS . ')'
        . ' END)';

    private const string POINTS = '(tt.bronze * 15 + tt.silver * 30 + tt.gold * 90)';

    private const string EARNED_POINTS = '(ttp.bronze * 15 + ttp.silver * 30 + ttp.gold * 90)';

    /**
     * The number of obtainable trophies of each type, named after the type, for a query over trophy
     * (alias t) and trophy_meta (alias tm). The condition can limit them further, for example to
     * earned ones.
     */
    #[\NoDiscard]
    public static function countsPerType(string $condition = '1 = 1'): string
    {
        $obtainable = TrophyMetaStatus::Obtainable->value;

        return implode(', ', array_map(
            static fn (TrophyType $type): string => "COUNT(CASE WHEN t.type = '{$type->value}'"
                . " AND tm.status = {$obtainable} AND {$condition} THEN 1 END) AS {$type->value}",
            TrophyType::cases()
        ));
    }
}
