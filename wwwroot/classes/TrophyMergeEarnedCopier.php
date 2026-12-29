<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Admin\TrophyMergeProgressListener;
use Throwable;

/**
 * Copies player trophy-earned progress from child titles into merge parents.
 *
 * A trophy of a merge parent is earned if any child has it earned, with the earliest date and the
 * highest progress among the children.
 */
final readonly class TrophyMergeEarnedCopier
{
    public function __construct(private PDO $database)
    {
    }

    public function copyTrophyMapping(
        string $childNpCommunicationId,
        string $childGroupId,
        int $childOrderId,
        string $parentNpCommunicationId,
        string $parentGroupId,
        int $parentOrderId
    ): void {
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            SELECT
                new.trophy_id,
                new.account_id,
                new.earned_date,
                new.progress,
                new.earned
            FROM (
                SELECT
                    parent_trophy.id AS trophy_id,
                    child.account_id AS account_id,
                    CASE
                        WHEN existing.earned_date IS NULL THEN child.earned_date
                        WHEN child.earned_date IS NULL THEN existing.earned_date
                        WHEN child.earned_date < existing.earned_date THEN child.earned_date
                        ELSE existing.earned_date
                    END AS earned_date,
                    CASE
                        WHEN existing.progress IS NULL THEN child.progress
                        WHEN child.progress IS NULL THEN existing.progress
                        WHEN child.progress > existing.progress THEN child.progress
                        ELSE existing.progress
                    END AS progress,
                    CASE
                        WHEN child.earned = 1 THEN 1
                        WHEN existing.earned = 1 THEN 1
                        ELSE COALESCE(existing.earned, 0)
                    END AS earned
                FROM
                    trophy AS child_trophy
                JOIN trophy AS parent_trophy
                    ON parent_trophy.np_communication_id = :parent_np_communication_id
                    AND parent_trophy.group_id = :parent_group_id
                    AND parent_trophy.order_id = :parent_order_id
                JOIN trophy_earned AS child ON child.trophy_id = child_trophy.id
                LEFT JOIN trophy_earned AS existing ON existing.trophy_id = parent_trophy.id
                    AND existing.account_id = child.account_id
                WHERE
                    child_trophy.np_communication_id = :child_np_communication_id
                    AND child_trophy.order_id = :child_order_id
            ) AS new
            ON DUPLICATE KEY
            UPDATE
                earned_date = new.earned_date,
                progress = new.progress,
                earned = new.earned
SQL
        );
        $query->bindValue(':child_np_communication_id', $childNpCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':child_order_id', $childOrderId, PDO::PARAM_INT);
        $query->bindValue(':parent_np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':parent_group_id', $parentGroupId, PDO::PARAM_STR);
        $query->bindValue(':parent_order_id', $parentOrderId, PDO::PARAM_INT);
        $query->execute();
    }

    public function copyMergedTrophies(
        string $childNpCommunicationId,
        ?TrophyMergeProgressListener $progressListener = null
    ): void {
        $countQuery = $this->database->prepare(
            <<<'SQL'
            SELECT
                COUNT(*)
            FROM
                trophy_merge
            WHERE
                child_np_communication_id = :child_np_communication_id
SQL
        );
        $countQuery->bindValue(':child_np_communication_id', $childNpCommunicationId, PDO::PARAM_STR);
        $countQuery->execute();

        $total = (int) $countQuery->fetchColumn();

        if ($total === 0) {
            $this->notifyProgress($progressListener, 73, 'No merged trophies to copy.');

            return;
        }

        $this->notifyProgress(
            $progressListener,
            73,
            sprintf('Found %d merged trophies to copy…', $total)
        );

        $mergeSourceCte = <<<'SQL'
            WITH merge_source AS (
                SELECT
                    parent_trophy.id AS parent_trophy_id,
                    child.account_id,
                    child.earned_date,
                    child.progress,
                    child.earned
                FROM trophy_merge AS tm
                JOIN trophy AS child_trophy
                    ON child_trophy.np_communication_id = tm.child_np_communication_id
                    AND child_trophy.group_id = tm.child_group_id
                    AND child_trophy.order_id = tm.child_order_id
                JOIN trophy AS parent_trophy
                    ON parent_trophy.np_communication_id = tm.parent_np_communication_id
                    AND parent_trophy.group_id = tm.parent_group_id
                    AND parent_trophy.order_id = tm.parent_order_id
                JOIN trophy_earned AS child ON child.trophy_id = child_trophy.id
                WHERE tm.child_np_communication_id = :child_np_communication_id
            )
        SQL;

        $insertMissingParentEarned = $this->database->prepare(
            "INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)\n"
            . $mergeSourceCte
            . <<<'SQL'
            SELECT
                source.parent_trophy_id,
                source.account_id,
                source.earned_date,
                source.progress,
                source.earned
            FROM merge_source AS source
            LEFT JOIN trophy_earned AS parent ON parent.trophy_id = source.parent_trophy_id
                AND parent.account_id = source.account_id
            WHERE parent.account_id IS NULL
SQL
        );
        $insertMissingParentEarned->bindValue(':child_np_communication_id', $childNpCommunicationId, PDO::PARAM_STR);
        $insertMissingParentEarned->execute();

        $synchronizeExistingEarned = $this->database->prepare(
            $mergeSourceCte . <<<'SQL'
            UPDATE trophy_earned AS parent
            JOIN merge_source AS source ON source.parent_trophy_id = parent.trophy_id
                AND source.account_id = parent.account_id
            SET
                parent.earned_date = CASE
                    WHEN parent.earned_date IS NULL THEN source.earned_date
                    WHEN source.earned_date IS NULL THEN parent.earned_date
                    WHEN source.earned_date < parent.earned_date THEN source.earned_date
                    ELSE parent.earned_date
                END,
                parent.progress = CASE
                    WHEN parent.progress IS NULL THEN source.progress
                    WHEN source.progress IS NULL THEN parent.progress
                    WHEN source.progress > parent.progress THEN source.progress
                    ELSE parent.progress
                END,
                parent.earned = CASE
                    WHEN source.earned = 1 THEN 1
                    ELSE parent.earned
                END
SQL
        );
        $synchronizeExistingEarned->bindValue(':child_np_communication_id', $childNpCommunicationId, PDO::PARAM_STR);
        $synchronizeExistingEarned->execute();

        $this->notifyProgress(
            $progressListener,
            75,
            sprintf('Copying merged trophies… (%d/%d)', $total, $total)
        );
    }

    /**
     * Replaces what one player has in the parent with what the children they have now give together.
     * Unlike the copying above, this also removes what only a deleted child gave.
     */
    public function replacePlayerTrophies(string $parentNpCommunicationId, string $accountId): void
    {
        $this->database->beginTransaction();

        try {
            $delete = $this->database->prepare(
                <<<'SQL'
                DELETE FROM trophy_earned
                WHERE account_id = :account_id
                    AND trophy_id IN (
                        SELECT id FROM trophy WHERE np_communication_id = :parent_np_communication_id
                    )
                SQL
            );
            $delete->bindValue(':account_id', $accountId, PDO::PARAM_STR);
            $delete->bindValue(':parent_np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
            $delete->execute();

            $insert = $this->database->prepare(
                <<<'SQL'
                INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
                SELECT
                    parent_trophy.id,
                    child.account_id,
                    MIN(child.earned_date),
                    MAX(child.progress),
                    MAX(child.earned)
                FROM trophy_merge AS tm
                JOIN trophy_title_player AS child_title
                    ON child_title.np_communication_id = tm.child_np_communication_id
                    AND child_title.account_id = :account_id
                JOIN trophy AS child_trophy
                    ON child_trophy.np_communication_id = tm.child_np_communication_id
                    AND child_trophy.group_id = tm.child_group_id
                    AND child_trophy.order_id = tm.child_order_id
                JOIN trophy_earned AS child
                    ON child.trophy_id = child_trophy.id
                    AND child.account_id = child_title.account_id
                JOIN trophy AS parent_trophy
                    ON parent_trophy.np_communication_id = tm.parent_np_communication_id
                    AND parent_trophy.order_id = tm.parent_order_id
                WHERE tm.parent_np_communication_id = :parent_np_communication_id
                GROUP BY parent_trophy.id, child.account_id
                SQL
            );
            $insert->bindValue(':account_id', $accountId, PDO::PARAM_STR);
            $insert->bindValue(':parent_np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
            $insert->execute();

            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    private function notifyProgress(?TrophyMergeProgressListener $listener, int $percent, string $message): void
    {
        if ($listener === null) {
            return;
        }

        $listener->onProgress($percent, $message);
    }
}
