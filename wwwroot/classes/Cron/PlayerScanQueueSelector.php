<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayerStatus;

/**
 * Selects the next player for a worker scan from the tiered priority queue.
 *
 * Tiers are evaluated one at a time, in priority order, and the first tier
 * that yields a candidate wins. Each tier is a UNION ALL of index-friendly
 * branches that each return at most one row (ORDER BY ... LIMIT 1, with the
 * "already being scanned by another worker" filter applied inside the
 * branch), so MySQL can stop after the first matching index entry instead of
 * materialising and sorting every candidate of every tier on each call.
 *
 * The result is identical to ordering the union of all tiers by
 * (tier, priority_timestamp, online_id) and taking the first row: the
 * minimum of a union equals the minimum of the per-branch minimums. The one
 * deliberate difference is that tier 9 only considers NORMAL players, which
 * are the only players player_ranking is built from.
 *
 * Ranking tiers are split into per-index range seeks so MySQL can use
 * idx_pr_ranking_account / idx_pr_rarity_ranking_account /
 * idx_pr_in_game_rarity_ranking_account instead of filtering an OR across all
 * three ranking columns. Status tiers are split per status value so
 * player_idx_status_last_date_online_id delivers rows already in
 * (last_updated_date, online_id) order.
 *
 * Stale-player cutoffs are computed with MySQL NOW() so they stay aligned with
 * the database session clock and INTERVAL month arithmetic.
 */
final readonly class PlayerScanQueueSelector
{
    /**
     * @param list<string>|null $tierSqls Per-tier selection statements, highest priority first.
     */
    public function __construct(
        private PDO $database,
        private ?array $tierSqls = null,
    ) {
    }

    /**
     * @return array<string, mixed>|false
     */
    public function selectNextCandidate(int $workerId): array|false
    {
        foreach ($this->tierSqls ?? self::mysqlTierSqls() as $sql) {
            $query = $this->database->prepare($sql);

            $parameterCount = substr_count($sql, ':worker_id_');
            for ($index = 0; $index < $parameterCount; $index++) {
                $query->bindValue(':worker_id_' . $index, $workerId, PDO::PARAM_INT);
            }

            $query->execute();
            $player = $query->fetch(PDO::FETCH_ASSOC);
            $query->closeCursor();

            if ($player !== false) {
                return $player;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function mysqlTierSqls(): array
    {
        return self::buildTierSqls(<<<'SQL'
            SELECT
                NOW() AS now,
                NOW() - INTERVAL 1 HOUR AS cutoff_1h,
                NOW() - INTERVAL 1 DAY AS cutoff_1d,
                NOW() - INTERVAL 1 WEEK AS cutoff_1w,
                NOW() - INTERVAL 1 MONTH AS cutoff_1m,
                NOW() - INTERVAL 3 MONTH AS cutoff_3m
            SQL);
    }

    /**
     * @internal Visible for tests that need deterministic cutoff values on SQLite.
     *
     * @return list<string>
     */
    public static function tierSqlsWithLiteralCutoffs(
        string $now,
        string $cutoff1Hour,
        string $cutoff1Day,
        string $cutoff1Week,
        string $cutoff1Month,
        string $cutoff3Months,
    ): array {
        return self::buildTierSqls(sprintf(
            "SELECT
                '%s' AS now,
                '%s' AS cutoff_1h,
                '%s' AS cutoff_1d,
                '%s' AS cutoff_1w,
                '%s' AS cutoff_1m,
                '%s' AS cutoff_3m",
            $now,
            $cutoff1Hour,
            $cutoff1Day,
            $cutoff1Week,
            $cutoff1Month,
            $cutoff3Months,
        ));
    }

    /**
     * @return list<string>
     */
    private static function buildTierSqls(string $nowValuesSelect): array
    {
        $unavailableStatus = PlayerStatus::UNAVAILABLE->value;
        $normalStatus = PlayerStatus::NORMAL->value;
        $newPlayerStatus = PlayerStatus::NEW_PLAYER->value;
        $privateStatus = PlayerStatus::PRIVATE_PROFILE->value;
        $flaggedStatus = PlayerStatus::FLAGGED->value;
        $inactiveStatus = PlayerStatus::INACTIVE->value;

        $tiers = [
            // Tier 1: explicit queue requests, oldest request first.
            [<<<'SQL'
                SELECT
                    pq.online_id,
                    pq.request_time AS priority_timestamp,
                    p.account_id
                FROM
                    player_queue pq
                    LEFT JOIN player p ON p.online_id = pq.online_id
                WHERE
                    NOT EXISTS (
                        SELECT 1 FROM setting s
                        WHERE s.scanning = pq.online_id AND s.id != :worker_id
                    )
                ORDER BY
                    pq.request_time,
                    pq.online_id
                LIMIT 1
                SQL],
            // Tier 2: top 100 in any ranking, not scanned for an hour.
            self::rankingTierBranches('cutoff_1h', [
                'pr.ranking <= 100',
                'pr.rarity_ranking <= 100',
                'pr.in_game_rarity_ranking <= 100',
            ]),
            // Tier 3: top 1000 or around rank 10000 in any ranking, not scanned for a day.
            self::rankingTierBranches('cutoff_1d', [
                'pr.ranking <= 1000',
                'pr.rarity_ranking <= 1000',
                'pr.in_game_rarity_ranking <= 1000',
                'pr.ranking BETWEEN 9750 AND 10250',
                'pr.rarity_ranking BETWEEN 9750 AND 10250',
                'pr.in_game_rarity_ranking BETWEEN 9750 AND 10250',
            ]),
            // Tier 4: top 10000 in any ranking, not scanned for a week.
            self::rankingTierBranches('cutoff_1w', [
                'pr.ranking <= 10000',
                'pr.rarity_ranking <= 10000',
                'pr.in_game_rarity_ranking <= 10000',
            ], guard: true),
            // Tier 5: unavailable players, retried daily.
            [self::statusBranch($unavailableStatus, 'cutoff_1d')],
            // Tier 6: normal and new players outside the top 10000 in any ranking, weekly.
            [
                self::outsideTopTenThousandBranch($normalStatus),
                self::outsideTopTenThousandBranch($newPlayerStatus),
            ],
            // Tier 7: private profiles and players tagged as cheaters, monthly. The latter are only
            // checked for an opt-out and a private profile (FlaggedPlayerChecker).
            [
                self::statusBranch($privateStatus, 'cutoff_1m'),
                self::statusBranch($flaggedStatus, 'cutoff_1m'),
            ],
            // Tier 8: inactive players, every three months.
            [self::statusBranch($inactiveStatus, 'cutoff_3m')],
            // Tier 9: any ranked player, least recently scanned first.
            [self::rankedPlayerBranch($normalStatus)],
        ];

        return array_map(
            static fn (array $branches): string => self::buildTierSql($nowValuesSelect, $branches),
            $tiers,
        );
    }

    /**
     * Wrap single-row branches into one statement that returns the best row.
     * Each branch gets its own worker id parameter name because native
     * prepared statements cannot reuse a named placeholder.
     *
     * Each branch is a derived table so ORDER BY ... LIMIT inside a UNION ALL
     * member works on both MySQL and SQLite.
     *
     * @param list<string> $branches
     */
    private static function buildTierSql(string $nowValuesSelect, array $branches): string
    {
        $parts = [];

        foreach ($branches as $index => $branch) {
            $parts[] = sprintf(
                "SELECT * FROM (\n%s\n            ) AS b%d",
                str_replace(':worker_id', ':worker_id_' . $index, $branch),
                $index,
            );
        }

        $union = implode("\n            UNION ALL\n            ", $parts);

        return <<<SQL
            WITH
                now_values AS (
                    {$nowValuesSelect}
                )
            SELECT
                online_id,
                account_id
            FROM (
            {$union}
            ) AS a
            ORDER BY
                priority_timestamp,
                online_id
            LIMIT 1
            SQL;
    }

    /**
     * With $guard, each branch gets an EXISTS that depends only on the cutoff,
     * so MySQL evaluates it once as a single seek on
     * player_idx_status_last_date_online_id. When no NORMAL player is older
     * than the cutoff (the usual state for the weekly tier), the branch is
     * skipped instead of joining 10,000 ranking rows to player only to find
     * nothing. Only the weekly tier uses it: for the hourly and daily tiers the
     * guard is almost always true, and production showed it made them slower.
     * player_ranking is rebuilt from NORMAL players every few minutes; a ranked
     * player whose status changed since then was just scanned, so it is never
     * older than a week and the guard does not change which player is selected.
     *
     * @param list<string> $predicates
     * @return list<string>
     */
    private static function rankingTierBranches(string $cutoffColumn, array $predicates, bool $guard = false): array
    {
        $normalStatus = PlayerStatus::NORMAL->value;
        $guardSql = $guard
            ? <<<SQL

                    AND EXISTS (
                        SELECT 1 FROM player sp
                        WHERE sp.status = {$normalStatus} AND sp.last_updated_date < nv.{$cutoffColumn}
                    )
                SQL
            : '';
        $branches = [];

        foreach ($predicates as $predicate) {
            $branches[] = <<<SQL
                SELECT
                    p.online_id,
                    p.last_updated_date AS priority_timestamp,
                    p.account_id
                FROM
                    player_ranking pr
                    JOIN player p ON p.account_id = pr.account_id
                    JOIN now_values nv
                WHERE
                    {$predicate}
                    AND p.last_updated_date < nv.{$cutoffColumn}{$guardSql}
                    AND NOT EXISTS (
                        SELECT 1 FROM setting s
                        WHERE s.scanning = p.online_id AND s.id != :worker_id
                    )
                ORDER BY
                    p.last_updated_date,
                    p.online_id
                LIMIT 1
                SQL;
        }

        return $branches;
    }

    private static function statusBranch(int $status, string $cutoffColumn): string
    {
        return <<<SQL
            SELECT
                p.online_id,
                p.last_updated_date AS priority_timestamp,
                p.account_id
            FROM
                player p
                JOIN now_values nv
            WHERE
                p.status = {$status}
                AND p.last_updated_date < nv.{$cutoffColumn}
                AND NOT EXISTS (
                    SELECT 1 FROM setting s
                    WHERE s.scanning = p.online_id AND s.id != :worker_id
                )
            ORDER BY
                p.last_updated_date,
                p.online_id
            LIMIT 1
            SQL;
    }

    private static function outsideTopTenThousandBranch(int $status): string
    {
        return <<<SQL
            SELECT
                p.online_id,
                p.last_updated_date AS priority_timestamp,
                p.account_id
            FROM
                player p
                LEFT JOIN player_ranking pr ON pr.account_id = p.account_id
                JOIN now_values nv
            WHERE
                p.status = {$status}
                AND p.last_updated_date < nv.cutoff_1w
                AND (
                    pr.account_id IS NULL
                    OR (pr.ranking IS NULL OR pr.ranking > 10000)
                    OR (pr.rarity_ranking IS NULL OR pr.rarity_ranking > 10000)
                    OR (pr.in_game_rarity_ranking IS NULL OR pr.in_game_rarity_ranking > 10000)
                )
                AND NOT EXISTS (
                    SELECT 1 FROM setting s
                    WHERE s.scanning = p.online_id AND s.id != :worker_id
                )
            ORDER BY
                p.last_updated_date,
                p.online_id
            LIMIT 1
            SQL;
    }

    /**
     * player_ranking only holds NORMAL players (PlayerRankingUpdater rebuilds
     * it from status = NORMAL every few minutes), so filtering on that status
     * lets the branch walk player_idx_status_last_date_online_id in order and
     * stop at the first ranked player. JOIN_ORDER keeps MySQL from driving the
     * join from a full player_ranking scan plus filesort; SQLite ignores the
     * hint comment.
     */
    private static function rankedPlayerBranch(int $status): string
    {
        return <<<SQL
            SELECT /*+ JOIN_ORDER(p, pr) */
                p.online_id,
                p.last_updated_date AS priority_timestamp,
                p.account_id
            FROM
                player p
                JOIN player_ranking pr ON pr.account_id = p.account_id
            WHERE
                p.status = {$status}
                AND NOT EXISTS (
                    SELECT 1 FROM setting s
                    WHERE s.scanning = p.online_id AND s.id != :worker_id
                )
            ORDER BY
                p.last_updated_date,
                p.online_id
            LIMIT 1
            SQL;
    }
}
