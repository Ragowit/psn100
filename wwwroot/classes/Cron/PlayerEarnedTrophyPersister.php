<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayStation\UserTrophy;
use RuntimeException;

/**
 * Saves the trophies a player has earned or started in a title, and passes them on to the title it is
 * merged into.
 */
final readonly class PlayerEarnedTrophyPersister
{
    /**
     * An earned trophy stays earned, and keeps the date it was saved with.
     */
    private const string TITLE_RULES = <<<'SQL'
        earned_date = IF(trophy_earned.earned = 0, new.earned_date, trophy_earned.earned_date),
        progress = new.progress,
        earned = IF(trophy_earned.earned = 1, trophy_earned.earned, new.earned)
        SQL;

    /**
     * A merge parent combines its children: the earliest date, the highest progress, and earned if any
     * child is. A value one child lacks must not erase it for the others, and LEAST() and GREATEST()
     * return NULL when either side is NULL, hence the COALESCE() pairs.
     */
    private const string MERGE_PARENT_RULES = <<<'SQL'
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

    private PlayerScanTitleMetadataHelper $titleMetadataHelper;

    public function __construct(
        private PDO $database,
        ?PlayerScanTitleMetadataHelper $titleMetadataHelper = null,
    ) {
        $this->titleMetadataHelper = $titleMetadataHelper ?? new PlayerScanTitleMetadataHelper();
    }

    /**
     * @param list<UserTrophy> $trophies the player's progress on every trophy in the title
     */
    public function persistTrophies(string $npCommunicationId, string $accountId, array $trophies): void
    {
        $rows = $this->createRows($npCommunicationId, $accountId, $trophies);

        if ($rows === []) {
            return;
        }

        $this->saveRows($rows, self::TITLE_RULES);

        // Not looked up until now, because the statement above has to wait for a merge that is copying the
        // same trophies. After the wait, the trophies belong to a merge parent.
        $parentTrophyIds = $this->fetchMergeParentTrophyIds($npCommunicationId);
        $parentRows = [];

        foreach ($rows as [$trophyId, $rowAccountId, $earnedDate, $progress, $earned]) {
            if (isset($parentTrophyIds[$trophyId])) {
                $parentRows[] = [$parentTrophyIds[$trophyId], $rowAccountId, $earnedDate, $progress, $earned];
            }
        }

        if ($parentRows !== []) {
            $this->saveRows($parentRows, self::MERGE_PARENT_RULES);
        }
    }

    /**
     * @param list<UserTrophy> $trophies
     * @return list<array{int, string, string|null, int|null, int}> trophy id, account id, earned date,
     *     progress and earned of the trophies that the player has earned or started
     */
    private function createRows(string $npCommunicationId, string $accountId, array $trophies): array
    {
        $trophyIds = $this->fetchTrophyIds($npCommunicationId);
        $rows = [];

        foreach ($trophies as $trophy) {
            $progress = $trophy->progress() === '' ? null : (int) $trophy->progress();

            if (!$trophy->earned() && ($progress === null || $progress <= 0)) {
                continue;
            }

            $trophyId = $trophyIds[$trophy->id()] ?? throw new RuntimeException(sprintf(
                'Trophy %s/%d does not exist; sync the title before its earned trophies.',
                $npCommunicationId,
                $trophy->id()
            ));
            $earnedDate = $this->titleMetadataHelper->formatDateTimeForDatabase($trophy->earnedDateTime());
            $rows[] = [$trophyId, $accountId, $earnedDate, $progress, $trophy->earned() ? 1 : 0];
        }

        return $rows;
    }

    /**
     * Sony identifies a trophy by its order id, which is unique within the title.
     *
     * @return array<int, int> trophy ids by order id
     */
    private function fetchTrophyIds(string $npCommunicationId): array
    {
        $query = $this->database->prepare(
            'SELECT order_id, id FROM trophy WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * @return array<int, int> the trophy ids of the merge parent by the trophy ids of the title
     */
    private function fetchMergeParentTrophyIds(string $npCommunicationId): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT child.id, parent.id
            FROM trophy_merge tm
            JOIN trophy child
                ON child.np_communication_id = tm.child_np_communication_id
                AND child.group_id = tm.child_group_id
                AND child.order_id = tm.child_order_id
            JOIN trophy parent
                ON parent.np_communication_id = tm.parent_np_communication_id
                AND parent.order_id = tm.parent_order_id
            WHERE tm.child_np_communication_id = :np_communication_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * One statement for all trophies, so that they are written to disk together.
     *
     * @param non-empty-list<array{int, string, string|null, int|null, int}> $rows
     */
    private function saveRows(array $rows, string $rules): void
    {
        $placeholders = implode(', ', array_fill(0, count($rows), '(?, ?, ?, ?, ?)'));

        $query = $this->database->prepare(
            <<<SQL
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            VALUES {$placeholders} AS new
            ON DUPLICATE KEY UPDATE {$rules}
            SQL
        );
        $query->execute(array_merge(...$rows));
    }
}
