<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\DatabaseTransaction;

/**
 * Gives the trophies of a merged game to the players who have them in one of its versions.
 */
final readonly class MergedTrophyCopier
{
    /**
     * What a player has in a merged game when a row from another version, new, is added: the earliest date, the
     * highest progress, and earned if it is so in any version. A value that one of them lacks must not erase the
     * other's, and LEAST() and GREATEST() return NULL when either side is NULL, hence the COALESCE() pairs.
     */
    private const string UPDATE_RULES = <<<'SQL'
        earned_date = LEAST(
            COALESCE(trophy_earned.earned_date, new.earned_date),
            COALESCE(new.earned_date, trophy_earned.earned_date)
        ),
        progress = GREATEST(
            COALESCE(trophy_earned.progress, new.progress),
            COALESCE(new.progress, trophy_earned.progress)
        ),
        earned = GREATEST(trophy_earned.earned, new.earned)
        SQL;

    public function __construct(private PDO $database)
    {
    }

    /**
     * Adds what the players of the child have. One trophy at a time, in the order that the scans save them in, so
     * that the scans wait for this instead of ending up in a deadlock with it.
     *
     * @param array<int, int> $connections the parent's order ids by the child's
     * @param (\Closure(int, int): void)|null $onProgress receives the number of trophies done and in total
     */
    public function copy(string $child, string $parent, array $connections, ?\Closure $onProgress = null): void
    {
        $rules = self::UPDATE_RULES;
        $query = $this->database->prepare(
            <<<SQL
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            SELECT new.trophy_id, new.account_id, new.earned_date, new.progress, new.earned
            FROM (
                SELECT parent.id AS trophy_id, te.account_id, te.earned_date, te.progress, te.earned
                FROM trophy child
                JOIN trophy parent
                    ON parent.np_communication_id = :parent
                    AND parent.order_id = :parent_order_id
                JOIN trophy_earned te ON te.trophy_id = child.id
                WHERE child.np_communication_id = :child
                    AND child.order_id = :child_order_id
            ) AS new
            ON DUPLICATE KEY UPDATE {$rules}
            SQL
        );
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->bindValue(':parent', $parent, PDO::PARAM_STR);
        $completed = 0;
        ksort($connections);

        foreach ($connections as $childOrderId => $parentOrderId) {
            $query->bindValue(':child_order_id', $childOrderId, PDO::PARAM_INT);
            $query->bindValue(':parent_order_id', $parentOrderId, PDO::PARAM_INT);
            $query->execute();
            $completed++;

            if ($onProgress !== null) {
                $onProgress($completed, count($connections));
            }
        }
    }

    /**
     * Adds what one player has in the child, after a scan. Does nothing when the child is not merged.
     *
     * The connections are looked up in the same statement. A merge that wants to change them has to wait for it, or
     * the other way round. The scan would otherwise be able to give back what the merge has just taken away.
     */
    public function copyPlayerTrophies(string $child, string $accountId): void
    {
        $rules = self::UPDATE_RULES;
        $query = $this->database->prepare(
            <<<SQL
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            SELECT new.trophy_id, new.account_id, new.earned_date, new.progress, new.earned
            FROM (
                SELECT parent.id AS trophy_id, te.account_id, te.earned_date, te.progress, te.earned
                FROM trophy_merge tm
                JOIN trophy child
                    ON child.np_communication_id = tm.child_np_communication_id
                    AND child.order_id = tm.child_order_id
                JOIN trophy_earned te ON te.trophy_id = child.id AND te.account_id = :account_id
                JOIN trophy parent
                    ON parent.np_communication_id = tm.parent_np_communication_id
                    AND parent.order_id = tm.parent_order_id
                WHERE tm.child_np_communication_id = :child
            ) AS new
            ON DUPLICATE KEY UPDATE {$rules}
            SQL
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Builds trophies of a merged game again from all its versions. Unlike copy(), this also takes away what the
     * players only had from a trophy that is no longer connected.
     *
     * @param non-empty-list<int> $orderIds
     */
    public function rebuild(string $parent, array $orderIds): void
    {
        $placeholders = implode(', ', array_fill(0, count($orderIds), '?'));
        $delete = $this->database->prepare(
            "DELETE te
            FROM trophy t
            JOIN trophy_earned te ON te.trophy_id = t.id
            WHERE t.np_communication_id = ? AND t.order_id IN ({$placeholders})"
        );
        $delete->execute([$parent, ...$orderIds]);

        $insert = $this->database->prepare(
            "INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            SELECT parent.id, te.account_id, MIN(te.earned_date), MAX(te.progress), MAX(te.earned)
            FROM trophy_merge tm
            JOIN trophy parent
                ON parent.np_communication_id = tm.parent_np_communication_id
                AND parent.order_id = tm.parent_order_id
            JOIN trophy child
                ON child.np_communication_id = tm.child_np_communication_id
                AND child.order_id = tm.child_order_id
            JOIN trophy_earned te ON te.trophy_id = child.id
            WHERE tm.parent_np_communication_id = ? AND tm.parent_order_id IN ({$placeholders})
            GROUP BY parent.id, te.account_id"
        );
        $insert->execute([$parent, ...$orderIds]);
    }

    /**
     * Replaces everything that one player has in a merged game with what their games of today give together. Unlike
     * copy(), this also takes away what they only had from a game that they have deleted.
     */
    public function replacePlayerTrophies(string $parent, string $accountId): void
    {
        DatabaseTransaction::run($this->database, function () use ($parent, $accountId): void {
            $delete = $this->database->prepare(
                'DELETE FROM trophy_earned
                WHERE account_id = :account_id
                    AND trophy_id IN (SELECT id FROM trophy WHERE np_communication_id = :parent)'
            );
            $delete->bindValue(':account_id', $accountId, PDO::PARAM_STR);
            $delete->bindValue(':parent', $parent, PDO::PARAM_STR);
            $delete->execute();

            $insert = $this->database->prepare(
                'INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
                SELECT parent.id, te.account_id, MIN(te.earned_date), MAX(te.progress), MAX(te.earned)
                FROM trophy_merge tm
                JOIN trophy_title_player ttp
                    ON ttp.np_communication_id = tm.child_np_communication_id
                    AND ttp.account_id = :account_id
                JOIN trophy child
                    ON child.np_communication_id = tm.child_np_communication_id
                    AND child.order_id = tm.child_order_id
                JOIN trophy_earned te ON te.trophy_id = child.id AND te.account_id = ttp.account_id
                JOIN trophy parent
                    ON parent.np_communication_id = tm.parent_np_communication_id
                    AND parent.order_id = tm.parent_order_id
                WHERE tm.parent_np_communication_id = :parent
                GROUP BY parent.id, te.account_id'
            );
            $insert->bindValue(':account_id', $accountId, PDO::PARAM_STR);
            $insert->bindValue(':parent', $parent, PDO::PARAM_STR);
            $insert->execute();
        });
    }
}
