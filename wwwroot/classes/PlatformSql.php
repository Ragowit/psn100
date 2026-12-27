<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Shared SQL fragments for filtering trophy_title.platform.
 *
 * Platform values are comma-separated (often with spaces). PSVR must not match
 * PSVR2, so its predicate tokenizes after stripping spaces rather than using a
 * plain LIKE / REGEXP against the raw column.
 */
final readonly class PlatformSql
{
    public const string PSVR_TOKEN_MATCH =
        "CONCAT(',', REPLACE(tt.platform, ' ', ''), ',') LIKE '%,PSVR,%'";

    /**
     * @var array<string, string>
     */
    public const array CONDITIONS = [
        Platform::Pc->value => "tt.platform LIKE '%PC%'",
        Platform::Ps3->value => "tt.platform LIKE '%PS3%'",
        Platform::Ps4->value => "tt.platform LIKE '%PS4%'",
        Platform::Ps5->value => "tt.platform LIKE '%PS5%'",
        Platform::PsVita->value => "tt.platform LIKE '%PSVITA%'",
        Platform::PsVr->value => self::PSVR_TOKEN_MATCH,
        Platform::PsVr2->value => "tt.platform LIKE '%PSVR2%'",
    ];

    /**
     * @param list<string> $platformKeys
     * @return non-empty-string|null Parenthesized OR expression, or null when empty.
     */
    #[\NoDiscard]
    public static function buildOrExpression(array $platformKeys): ?string
    {
        $clauses = [];

        foreach ($platformKeys as $platformKey) {
            $condition = self::CONDITIONS[$platformKey] ?? null;
            if ($condition !== null) {
                $clauses[] = $condition;
            }
        }

        if ($clauses === []) {
            return null;
        }

        return '(' . implode(' OR ', $clauses) . ')';
    }

    /**
     * @param list<string> $platformKeys
     */
    #[\NoDiscard]
    public static function buildOrClause(array $platformKeys): string
    {
        $expression = self::buildOrExpression($platformKeys);

        return $expression === null ? '' : ' AND ' . $expression;
    }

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

    public static function conditionFor(Platform $platform): string
    {
        return self::CONDITIONS[$platform->value];
    }
}
