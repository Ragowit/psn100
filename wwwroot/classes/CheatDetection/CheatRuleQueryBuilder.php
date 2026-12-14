<?php

declare(strict_types=1);

require_once __DIR__ . '/CheatRule.php';
require_once __DIR__ . '/CheatRuleQuery.php';

/**
 * Builds one read-only query per rule. Every query returns the same columns:
 * account_id, online_id, status, game_id, game_name, first_earned_date,
 * second_earned_date and trophy_count.
 *
 * Queries drive from trophy_title_player for the rule's game and probe
 * trophy_earned by account_id, which is its partition key.
 */
final readonly class CheatRuleQueryBuilder
{
    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private string $driverName = 'mysql',
    ) {
    }

    #[\NoDiscard]
    public function build(CheatRule $rule, ?int $accountId = null): CheatRuleQuery
    {
        $parameters = [
            ':np_communication_id' => [$rule->npCommunicationId, PDO::PARAM_STR],
            ':order_id' => [$rule->orderId, PDO::PARAM_INT],
        ];

        $accountFilter = '';
        if ($accountId !== null) {
            $accountFilter = 'AND ttp.account_id = :account_id';
            $parameters[':account_id'] = [$accountId, PDO::PARAM_INT];
        }

        $sql = match ($rule->type) {
            CheatRuleType::UNOBTAINABLE => $this->buildUnobtainable($rule, $accountFilter, $parameters),
            CheatRuleType::PAIR_TIMING => $this->buildPairTiming($rule, $accountFilter, $parameters),
            CheatRuleType::AFTER_MARKER => $this->buildAfterMarker($rule, $accountFilter, $parameters),
        };

        return new CheatRuleQuery($sql, $parameters);
    }

    /**
     * @param array<string, array{0: int|string, 1: int}> $parameters
     */
    private function buildUnobtainable(CheatRule $rule, string $accountFilter, array &$parameters): string
    {
        $dateFilter = '';

        if ($rule->earnedFrom !== null) {
            $dateFilter .= ' AND te.earned_date >= :earned_from';
            $parameters[':earned_from'] = [$rule->earnedFrom->format(self::DATE_FORMAT), PDO::PARAM_STR];
        }

        if ($rule->earnedBefore !== null) {
            $dateFilter .= ' AND te.earned_date < :earned_before';
            $parameters[':earned_before'] = [$rule->earnedBefore->format(self::DATE_FORMAT), PDO::PARAM_STR];
        }

        return <<<SQL
            SELECT
                p.account_id,
                p.online_id,
                p.status,
                tt.id AS game_id,
                tt.name AS game_name,
                te.earned_date AS first_earned_date,
                NULL AS second_earned_date,
                NULL AS trophy_count
            FROM
                trophy_title_player ttp
            JOIN trophy_earned te ON
                te.account_id = ttp.account_id
                AND te.np_communication_id = ttp.np_communication_id
                AND te.order_id = :order_id
                AND te.earned = 1{$dateFilter}
            JOIN player p ON p.account_id = ttp.account_id
            LEFT JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
            WHERE
                ttp.np_communication_id = :np_communication_id
                {$accountFilter}
            ORDER BY
                p.online_id
            SQL;
    }

    /**
     * @param array<string, array{0: int|string, 1: int}> $parameters
     */
    private function buildPairTiming(CheatRule $rule, string $accountFilter, array &$parameters): string
    {
        $parameters[':second_order_id'] = [(int) $rule->secondOrderId, PDO::PARAM_INT];

        $difference = $this->secondsBetween('first_trophy.earned_date', 'second_trophy.earned_date');
        if ($rule->absoluteDifference) {
            $difference = 'ABS(' . $difference . ')';
        }

        $rangeFilter = '';
        if ($rule->minSeconds !== null) {
            $rangeFilter .= " AND {$difference} >= :min_seconds";
            $parameters[':min_seconds'] = [$rule->minSeconds, PDO::PARAM_INT];
        }

        if ($rule->maxSeconds !== null) {
            $rangeFilter .= " AND {$difference} <= :max_seconds";
            $parameters[':max_seconds'] = [$rule->maxSeconds, PDO::PARAM_INT];
        }

        return <<<SQL
            SELECT
                p.account_id,
                p.online_id,
                p.status,
                tt.id AS game_id,
                tt.name AS game_name,
                first_trophy.earned_date AS first_earned_date,
                second_trophy.earned_date AS second_earned_date,
                NULL AS trophy_count
            FROM
                trophy_title_player ttp
            JOIN trophy_earned first_trophy ON
                first_trophy.account_id = ttp.account_id
                AND first_trophy.np_communication_id = ttp.np_communication_id
                AND first_trophy.order_id = :order_id
                AND first_trophy.earned = 1
            JOIN trophy_earned second_trophy ON
                second_trophy.account_id = ttp.account_id
                AND second_trophy.np_communication_id = ttp.np_communication_id
                AND second_trophy.order_id = :second_order_id
                AND second_trophy.earned = 1
            JOIN player p ON p.account_id = ttp.account_id
            LEFT JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
            WHERE
                ttp.np_communication_id = :np_communication_id
                {$accountFilter}{$rangeFilter}
            ORDER BY
                p.online_id
            SQL;
    }

    /**
     * @param array<string, array{0: int|string, 1: int}> $parameters
     */
    private function buildAfterMarker(CheatRule $rule, string $accountFilter, array &$parameters): string
    {
        $parameters[':min_count'] = [(int) $rule->minCount, PDO::PARAM_INT];

        return <<<SQL
            SELECT
                p.account_id,
                p.online_id,
                p.status,
                tt.id AS game_id,
                tt.name AS game_name,
                counter.marker_earned_date AS first_earned_date,
                NULL AS second_earned_date,
                counter.trophy_count
            FROM (
                SELECT
                    ttp.account_id,
                    ttp.np_communication_id,
                    marker.earned_date AS marker_earned_date,
                    COUNT(*) AS trophy_count
                FROM
                    trophy_title_player ttp
                JOIN trophy_earned marker ON
                    marker.account_id = ttp.account_id
                    AND marker.np_communication_id = ttp.np_communication_id
                    AND marker.order_id = :order_id
                    AND marker.earned = 1
                JOIN trophy_earned te ON
                    te.account_id = ttp.account_id
                    AND te.np_communication_id = ttp.np_communication_id
                    AND te.order_id != marker.order_id
                    AND te.earned = 1
                    AND te.earned_date >= marker.earned_date
                WHERE
                    ttp.np_communication_id = :np_communication_id
                    {$accountFilter}
                GROUP BY
                    ttp.account_id,
                    ttp.np_communication_id,
                    marker.earned_date
                HAVING
                    COUNT(*) >= :min_count
            ) counter
            JOIN player p ON p.account_id = counter.account_id
            LEFT JOIN trophy_title tt ON tt.np_communication_id = counter.np_communication_id
            ORDER BY
                p.online_id
            SQL;
    }

    private function secondsBetween(string $from, string $to): string
    {
        if ($this->driverName === 'sqlite') {
            return "(CAST(strftime('%s', {$to}) AS INTEGER) - CAST(strftime('%s', {$from}) AS INTEGER))";
        }

        return "TIMESTAMPDIFF(SECOND, {$from}, {$to})";
    }
}
