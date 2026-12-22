<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

final readonly class CheatRuleRepository
{
    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private PDO $database,
    ) {
    }

    /**
     * @return list<CheatRule>
     */
    #[\NoDiscard]
    public function findActive(): array
    {
        return $this->fetchRules('SELECT * FROM cheat_rule WHERE is_active = 1 ORDER BY label, id');
    }

    /**
     * Active rules for the games a player has played.
     *
     * @return list<CheatRule>
     */
    #[\NoDiscard]
    public function findActiveForAccount(int $accountId): array
    {
        return $this->fetchRules(
            <<<'SQL'
            SELECT
                r.*
            FROM
                cheat_rule r
            JOIN trophy_title_player ttp ON
                ttp.np_communication_id = r.np_communication_id
                AND ttp.account_id = :account_id
            WHERE
                r.is_active = 1
            ORDER BY
                r.label,
                r.id
            SQL,
            [':account_id' => [$accountId, PDO::PARAM_INT]]
        );
    }

    /**
     * @return list<CheatRule>
     */
    #[\NoDiscard]
    public function findAll(): array
    {
        return $this->fetchRules('SELECT * FROM cheat_rule ORDER BY is_active DESC, label, id');
    }

    #[\NoDiscard]
    public function findById(int $id): ?CheatRule
    {
        return $this->fetchRules(
            'SELECT * FROM cheat_rule WHERE id = :id',
            [':id' => [$id, PDO::PARAM_INT]]
        )[0] ?? null;
    }

    /**
     * Stores a new rule and returns it with its id.
     */
    public function insert(CheatRule $rule): CheatRule
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO cheat_rule (
                rule_type, mode, is_active, np_communication_id, label, order_id, second_order_id,
                earned_from, earned_before, absolute_difference, min_seconds, max_seconds, min_count, note
            ) VALUES (
                :rule_type, :mode, :is_active, :np_communication_id, :label, :order_id, :second_order_id,
                :earned_from, :earned_before, :absolute_difference, :min_seconds, :max_seconds, :min_count, :note
            )
            SQL
        );
        $statement->bindValue(':rule_type', $rule->type->value, PDO::PARAM_STR);
        $statement->bindValue(':mode', $rule->mode->value, PDO::PARAM_STR);
        $statement->bindValue(':is_active', $rule->isActive ? 1 : 0, PDO::PARAM_INT);
        $statement->bindValue(':np_communication_id', $rule->npCommunicationId, PDO::PARAM_STR);
        $statement->bindValue(':label', $rule->label, PDO::PARAM_STR);
        $statement->bindValue(':order_id', $rule->orderId, PDO::PARAM_INT);
        $this->bindNullableInt($statement, ':second_order_id', $rule->secondOrderId);
        $this->bindNullableDate($statement, ':earned_from', $rule->earnedFrom);
        $this->bindNullableDate($statement, ':earned_before', $rule->earnedBefore);
        $statement->bindValue(':absolute_difference', $rule->absoluteDifference ? 1 : 0, PDO::PARAM_INT);
        $this->bindNullableInt($statement, ':min_seconds', $rule->minSeconds);
        $this->bindNullableInt($statement, ':max_seconds', $rule->maxSeconds);
        $this->bindNullableInt($statement, ':min_count', $rule->minCount);
        $statement->bindValue(':note', $rule->note, PDO::PARAM_STR);
        $statement->execute();

        $stored = $this->findById((int) $this->database->lastInsertId());
        if ($stored === null) {
            throw new RuntimeException('The new cheat rule could not be read back.');
        }

        return $stored;
    }

    /**
     * Stores the rule's definition (type, game, trophies, thresholds, label, note).
     * Mode and on/off state are left alone: they have their own actions.
     */
    public function update(CheatRule $rule): void
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            UPDATE cheat_rule
            SET
                rule_type = :rule_type,
                np_communication_id = :np_communication_id,
                label = :label,
                order_id = :order_id,
                second_order_id = :second_order_id,
                earned_from = :earned_from,
                earned_before = :earned_before,
                absolute_difference = :absolute_difference,
                min_seconds = :min_seconds,
                max_seconds = :max_seconds,
                min_count = :min_count,
                note = :note
            WHERE
                id = :id
            SQL
        );
        $statement->bindValue(':rule_type', $rule->type->value, PDO::PARAM_STR);
        $statement->bindValue(':np_communication_id', $rule->npCommunicationId, PDO::PARAM_STR);
        $statement->bindValue(':label', $rule->label, PDO::PARAM_STR);
        $statement->bindValue(':order_id', $rule->orderId, PDO::PARAM_INT);
        $this->bindNullableInt($statement, ':second_order_id', $rule->secondOrderId);
        $this->bindNullableDate($statement, ':earned_from', $rule->earnedFrom);
        $this->bindNullableDate($statement, ':earned_before', $rule->earnedBefore);
        $statement->bindValue(':absolute_difference', $rule->absoluteDifference ? 1 : 0, PDO::PARAM_INT);
        $this->bindNullableInt($statement, ':min_seconds', $rule->minSeconds);
        $this->bindNullableInt($statement, ':max_seconds', $rule->maxSeconds);
        $this->bindNullableInt($statement, ':min_count', $rule->minCount);
        $statement->bindValue(':note', $rule->note, PDO::PARAM_STR);
        $statement->bindValue(':id', $rule->id, PDO::PARAM_INT);
        $statement->execute();
    }

    public function delete(int $id): void
    {
        $statement = $this->database->prepare('DELETE FROM cheat_rule WHERE id = :id');
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * Takes an exclusive lock on every rule row (MySQL) and returns the rule.
     * Rule changes that can release players call this first, so they run one at
     * a time and wait for in-flight checks and re-runs (which hold shared locks
     * on the rules they write findings for). Call inside a transaction, before
     * any other read.
     */
    #[\NoDiscard]
    public function lockAllAndFind(int $id): ?CheatRule
    {
        $statement = $this->database->prepare('SELECT id FROM cheat_rule ORDER BY id' . $this->lockClause(
            'FOR UPDATE'
        ));
        $statement->execute();
        $statement->fetchAll();

        return $this->findById($id);
    }

    /**
     * Re-reads rules with a shared row lock (MySQL) before findings based on them
     * are written. Call inside a transaction.
     *
     * @param list<int> $ids
     * @return array<int, CheatRule> rule id => current rule
     */
    #[\NoDiscard]
    public function lockForShare(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        $parameters = [];
        foreach ($ids as $index => $id) {
            $parameters[':id' . $index] = [$id, PDO::PARAM_INT];
        }

        $rules = $this->fetchRules(
            sprintf(
                'SELECT * FROM cheat_rule WHERE id IN (%s) ORDER BY id%s',
                implode(', ', array_keys($parameters)),
                $this->lockClause('FOR SHARE')
            ),
            $parameters
        );

        $byId = [];
        foreach ($rules as $rule) {
            $byId[$rule->id] = $rule;
        }

        return $byId;
    }

    public function updateMode(int $id, CheatRuleMode $mode): void
    {
        $statement = $this->database->prepare('UPDATE cheat_rule SET mode = :mode WHERE id = :id');
        $statement->bindValue(':mode', $mode->value, PDO::PARAM_STR);
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();
    }

    public function updateActive(int $id, bool $isActive): void
    {
        $statement = $this->database->prepare('UPDATE cheat_rule SET is_active = :is_active WHERE id = :id');
        $statement->bindValue(':is_active', $isActive ? 1 : 0, PDO::PARAM_INT);
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * @param array<string, array{0: int|string, 1: int}> $parameters
     * @return list<CheatRule>
     */
    private function fetchRules(string $sql, array $parameters = []): array
    {
        $statement = $this->database->prepare($sql);
        foreach ($parameters as $name => [$value, $type]) {
            $statement->bindValue($name, $value, $type);
        }
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            CheatRule::fromRow(...),
            $rows
        );
    }

    private function lockClause(string $clause): string
    {
        // SQLite (tests) has no row locks and serializes writers anyway.
        return $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' ' . $clause : '';
    }

    private function bindNullableInt(PDOStatement $statement, string $name, ?int $value): void
    {
        $statement->bindValue($name, $value, $value === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    }

    private function bindNullableDate(PDOStatement $statement, string $name, ?DateTimeImmutable $value): void
    {
        if ($value === null) {
            $statement->bindValue($name, null, PDO::PARAM_NULL);

            return;
        }

        $statement->bindValue($name, $value->format(self::DATE_FORMAT), PDO::PARAM_STR);
    }
}
