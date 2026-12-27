<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use PDO;
use PSN100\PlayerStatus;

/**
 * Stores which rules matched which players (player_cheat_finding).
 */
final readonly class CheatFindingRepository
{
    /**
     * Findings that may be replaced: those of players who are not flagged, and
     * those of review rules (which never flag anyone, so they explain no flag).
     * Findings without a player row are the kept record of a deleted cheater.
     */
    private const string REPLACEABLE_CONDITION = '(
        EXISTS (
            SELECT 1
            FROM player p
            WHERE p.account_id = player_cheat_finding.account_id
                AND p.status != :flagged_status
        )
        OR EXISTS (
            SELECT 1
            FROM cheat_rule r
            WHERE r.id = player_cheat_finding.rule_id
                AND r.mode = \'review\'
        )
    )';

    public function __construct(
        private PDO $database,
    ) {
    }

    /**
     * Replaces the stored findings for one rule. Auto-rule findings of flagged
     * players are kept even when they no longer match, so a flag can always be traced back to
     * the rule that set it and released when that rule is turned off.
     *
     * @param list<CheatFinding> $findings
     */
    public function replaceForRule(CheatRule $rule, array $findings): void
    {
        $statement = $this->database->prepare(
            'DELETE FROM player_cheat_finding WHERE rule_id = :rule_id AND ' . self::REPLACEABLE_CONDITION
        );
        $statement->bindValue(':rule_id', $rule->id, PDO::PARAM_INT);
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        $this->upsertAll($findings);
    }

    /**
     * Replaces the stored findings for one player. A flagged player's auto-rule
     * findings are only added to, never removed (see replaceForRule()).
     *
     * @param list<CheatFinding> $findings
     */
    public function replaceForAccount(int $accountId, array $findings): void
    {
        $statement = $this->database->prepare(
            'DELETE FROM player_cheat_finding WHERE account_id = :account_id AND ' . self::REPLACEABLE_CONDITION
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        $this->upsertAll($findings);
    }

    public function deleteForRule(int $ruleId): void
    {
        $statement = $this->database->prepare('DELETE FROM player_cheat_finding WHERE rule_id = :rule_id');
        $statement->bindValue(':rule_id', $ruleId, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * @return array<int, int> rule id => number of players with a stored finding
     */
    #[\NoDiscard]
    public function countByRule(): array
    {
        $statement = $this->database->prepare(
            'SELECT rule_id, COUNT(*) AS player_count FROM player_cheat_finding GROUP BY rule_id'
        );
        $statement->execute();

        $counts = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(int) $row['rule_id']] = (int) $row['player_count'];
        }

        return $counts;
    }

    /**
     * Players matched by an active review rule who are not flagged and not matched by any
     * active auto rule, so that a person has to decide.
     */
    #[\NoDiscard]
    public function countPlayersNeedingReview(): int
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            SELECT
                COUNT(DISTINCT f.account_id)
            FROM
                player_cheat_finding f
                JOIN cheat_rule r ON r.id = f.rule_id
                JOIN player p ON p.account_id = f.account_id
            WHERE
                r.is_active = 1
                AND r.mode = 'review'
                AND p.status != :flagged_status
                AND NOT EXISTS (
                    SELECT 1
                    FROM player_cheat_finding other
                    JOIN cheat_rule auto_rule ON auto_rule.id = other.rule_id
                    WHERE
                        other.account_id = f.account_id
                        AND auto_rule.is_active = 1
                        AND auto_rule.mode = 'auto'
                )
            SQL
        );
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * Flagged players who would no longer be flagged if the given rule stopped
     * counting: they have a finding for the rule, no finding for any other
     * active auto rule, and were not flagged by hand.
     *
     * @return list<array{account_id: int, online_id: string}>
     */
    #[\NoDiscard]
    public function findPlayersOnlyFlaggedByRule(int $ruleId): array
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            SELECT
                p.account_id,
                p.online_id
            FROM
                player_cheat_finding f
            JOIN player p ON p.account_id = f.account_id
            WHERE
                f.rule_id = :rule_id
                AND p.status = :flagged_status
                AND NOT EXISTS (
                    SELECT 1
                    FROM player_cheat_manual_flag m
                    WHERE m.account_id = f.account_id
                )
                AND NOT EXISTS (
                    SELECT 1
                    FROM player_cheat_finding other
                    JOIN cheat_rule r ON r.id = other.rule_id
                    WHERE
                        other.account_id = f.account_id
                        AND other.rule_id != :other_rule_id
                        AND r.is_active = 1
                        AND r.mode = 'auto'
                )
            ORDER BY
                p.online_id
            SQL
        );
        $statement->bindValue(':rule_id', $ruleId, PDO::PARAM_INT);
        $statement->bindValue(':other_rule_id', $ruleId, PDO::PARAM_INT);
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            static fn(array $row): array => [
                'account_id' => (int) $row['account_id'],
                'online_id' => (string) $row['online_id'],
            ],
            $rows
        );
    }

    /**
     * @param list<CheatFinding> $findings
     */
    private function upsertAll(array $findings): void
    {
        if ($findings === []) {
            return;
        }

        $delete = $this->database->prepare(
            'DELETE FROM player_cheat_finding WHERE account_id = :account_id AND rule_id = :rule_id'
        );
        $statement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player_cheat_finding (
                account_id, rule_id, np_communication_id, first_earned_date, second_earned_date, trophy_count
            ) VALUES (
                :account_id, :rule_id, :np_communication_id, :first_earned_date, :second_earned_date, :trophy_count
            )
            SQL
        );

        foreach ($findings as $finding) {
            $delete->bindValue(':account_id', $finding->accountId, PDO::PARAM_INT);
            $delete->bindValue(':rule_id', $finding->rule->id, PDO::PARAM_INT);
            $delete->execute();

            $statement->bindValue(':account_id', $finding->accountId, PDO::PARAM_INT);
            $statement->bindValue(':rule_id', $finding->rule->id, PDO::PARAM_INT);
            $statement->bindValue(':np_communication_id', $finding->rule->npCommunicationId, PDO::PARAM_STR);
            $statement->bindValue(
                ':first_earned_date',
                $finding->firstEarnedDate,
                $finding->firstEarnedDate === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );
            $statement->bindValue(
                ':second_earned_date',
                $finding->secondEarnedDate,
                $finding->secondEarnedDate === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );
            $statement->bindValue(
                ':trophy_count',
                $finding->trophyCount,
                $finding->trophyCount === null ? PDO::PARAM_NULL : PDO::PARAM_INT
            );
            $statement->execute();
        }
    }
}
