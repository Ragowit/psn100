<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Conditions on the platforms of a game. The column trophy_title.platform has the names of all of them, separated
 * by commas and often with a space after each.
 */
final readonly class PlatformSql
{
    /**
     * Platforms in release order, for breaking ties between lists released the same day.
     */
    public const array RELEASE_ORDER = [
        Platform::Ps3,
        Platform::PsVita,
        Platform::Ps4,
        Platform::PsVr,
        Platform::Ps5,
        Platform::PsVr2,
    ];

    /**
     * A list's position in RELEASE_ORDER (1 = PS3 ... 6 = PSVR2). A list on several platforms counts
     * as its earliest one, or as its latest one when $latest is true. Other platforms count as 7
     * (earliest) or 0 (latest), so they come after the known ones in both directions.
     *
     * @return non-empty-string
     */
    #[\NoDiscard]
    public static function releaseOrderRank(bool $latest = false): string
    {
        $ranked = [];
        foreach (self::RELEASE_ORDER as $index => $platform) {
            $ranked[$index + 1] = self::conditionFor($platform);
        }

        if ($latest) {
            krsort($ranked);
        }

        $cases = '';
        foreach ($ranked as $rank => $condition) {
            $cases .= sprintf(' WHEN %s THEN %d', $condition, $rank);
        }

        return sprintf('(CASE%s ELSE %d END)', $cases, $latest ? 0 : count(self::RELEASE_ORDER) + 1);
    }

    /**
     * Whether trophy_title tt is a game on the platform.
     *
     * @return non-empty-string
     */
    #[\NoDiscard]
    public static function conditionFor(Platform $platform): string
    {
        // The name PSVR is also a part of PSVR2.
        return $platform === Platform::PsVr
            ? "CONCAT(',', REPLACE(tt.platform, ' ', ''), ',') LIKE '%,PSVR,%'"
            : "tt.platform LIKE '%{$platform->label()}%'";
    }
}
