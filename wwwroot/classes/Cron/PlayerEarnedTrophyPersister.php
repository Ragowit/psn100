<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Persists player trophy earned/progress rows during scans and propagates state to
 * merge-parent trophies when mappings exist.
 *
 * Encapsulates trophy_earned upsert logic that was previously embedded in ThirtyMinuteCronJob.
 */
final readonly class PlayerEarnedTrophyPersister
{
    private PlayerScanTitleMetadataHelper $titleMetadataHelper;

    public function __construct(
        private PDO $database,
        ?PlayerScanTitleMetadataHelper $titleMetadataHelper = null,
    ) {
        $this->titleMetadataHelper = $titleMetadataHelper ?? new PlayerScanTitleMetadataHelper();
    }

    public function persistEarnedTrophy(
        string $npCommunicationId,
        string $groupId,
        int $orderId,
        string $accountId,
        bool $earned,
        string $rawProgress,
        string $rawEarnedDateTime,
    ): void {
        $earnedDate = $rawEarnedDateTime === ''
            ? null
            : $this->titleMetadataHelper->formatDateTimeForDatabase($rawEarnedDateTime);
        $progress = $rawProgress === '' ? null : (int) $rawProgress;

        $trophyIds = $this->findTrophyIds($npCommunicationId, $groupId, $orderId);

        $this->upsertChildEarnedTrophy($trophyIds['trophy_id'], $accountId, $earnedDate, $progress, $earned);

        if ($trophyIds['parent_trophy_id'] === null) {
            return;
        }

        $this->upsertParentEarnedTrophy($trophyIds['parent_trophy_id'], $accountId, $earnedDate, $progress, $earned);
    }

    /**
     * Resolves the trophy id and, when the trophy is merged, its merge parent's trophy id.
     *
     * @return array{trophy_id: int, parent_trophy_id: int|null}
     */
    private function findTrophyIds(string $npCommunicationId, string $groupId, int $orderId): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                t.id AS trophy_id,
                parent.id AS parent_trophy_id
            FROM trophy t
            LEFT JOIN trophy_merge tm
                ON tm.child_np_communication_id = t.np_communication_id
                AND tm.child_group_id = t.group_id
                AND tm.child_order_id = t.order_id
            LEFT JOIN trophy parent
                ON parent.np_communication_id = tm.parent_np_communication_id
                AND parent.order_id = tm.parent_order_id
            WHERE t.np_communication_id = :np_communication_id
                AND t.group_id = :group_id
                AND t.order_id = :order_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':group_id', $groupId, PDO::PARAM_STR);
        $query->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $query->execute();
        $row = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            throw new RuntimeException(sprintf(
                'Trophy %s/%s/%d does not exist; sync the title before its earned trophies.',
                $npCommunicationId,
                $groupId,
                $orderId
            ));
        }

        return [
            'trophy_id' => (int) $row['trophy_id'],
            'parent_trophy_id' => $row['parent_trophy_id'] === null ? null : (int) $row['parent_trophy_id'],
        ];
    }

    private function upsertChildEarnedTrophy(
        int $trophyId,
        string $accountId,
        ?string $earnedDate,
        ?int $progress,
        bool $earned,
    ): void {
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            VALUES (:trophy_id, :account_id, :earned_date, :progress, :earned) AS new
            ON DUPLICATE KEY UPDATE
                earned_date = IF(trophy_earned.earned = 0, new.earned_date, trophy_earned.earned_date),
                progress = new.progress,
                -- earned never goes 1→0; only insert as 0/1 or promote 0→1.
                earned = IF(trophy_earned.earned = 1, trophy_earned.earned, new.earned)
            SQL
        );
        $this->bindEarnedValues($query, $trophyId, $accountId, $earnedDate, $progress, $earned);
        $query->execute();
    }

    /**
     * A merge parent combines its children: the earliest date, the highest progress, and earned if any
     * child is. A value one child lacks must not erase it for the others, and LEAST() and GREATEST()
     * return NULL when either side is NULL, hence the COALESCE() pairs.
     */
    private function upsertParentEarnedTrophy(
        int $trophyId,
        string $accountId,
        ?string $earnedDate,
        ?int $progress,
        bool $earned,
    ): void {
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            VALUES (:trophy_id, :account_id, :earned_date, :progress, :earned) AS new
            ON DUPLICATE KEY UPDATE
                earned_date = LEAST(
                    COALESCE(trophy_earned.earned_date, new.earned_date),
                    COALESCE(new.earned_date, trophy_earned.earned_date)
                ),
                progress = GREATEST(
                    COALESCE(trophy_earned.progress, new.progress),
                    COALESCE(new.progress, trophy_earned.progress)
                ),
                earned = GREATEST(trophy_earned.earned, new.earned)
            SQL
        );
        $this->bindEarnedValues($query, $trophyId, $accountId, $earnedDate, $progress, $earned);
        $query->execute();
    }

    private function bindEarnedValues(
        PDOStatement $query,
        int $trophyId,
        string $accountId,
        ?string $earnedDate,
        ?int $progress,
        bool $earned,
    ): void {
        $query->bindValue(':trophy_id', $trophyId, PDO::PARAM_INT);
        // Account IDs are stored as BIGINT UNSIGNED. Bind as string to avoid
        // truncating larger values when PHP integers overflow.
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':earned_date', $earnedDate, $earnedDate === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $query->bindValue(':progress', $progress, $progress === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $query->bindValue(':earned', $earned ? 1 : 0, PDO::PARAM_INT);
    }
}
