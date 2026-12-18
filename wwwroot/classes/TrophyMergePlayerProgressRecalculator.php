<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Recalculates trophy group/title player progress aggregates for merged titles.
 *
 * Encapsulates the INSERT…SELECT SQL previously embedded in
 * TrophyMergePlayerProgressUpdater so that updater can focus on resolving
 * parent/child relationships and orchestrating recalculation.
 */
class TrophyMergePlayerProgressRecalculator
{
    public function __construct(
        private readonly PDO $database,
    ) {
    }

    /**
     * Recalculates trophy_group_player rows of the merge parent for players of the given children.
     *
     * Only the parent groups that the given children map into are recalculated. Pass an account
     * range to limit the work to one batch of players.
     *
     * @param list<string> $childNpCommunicationIds
     */
    public function recalculateGroupPlayer(
        string $parentNpCommunicationId,
        array $childNpCommunicationIds,
        ?TrophyMergeAccountRange $accountRange = null,
    ): void {
        if ($childNpCommunicationIds === []) {
            throw new RuntimeException('Unable to locate child trophy titles.');
        }

        $childPlaceholders = [];
        foreach (array_keys($childNpCommunicationIds) as $index) {
            $childPlaceholders[] = ':child_np_' . $index;
        }
        $childListSql = implode(', ', $childPlaceholders);
        $bronze = TrophyType::Bronze->value;
        $silver = TrophyType::Silver->value;
        $gold = TrophyType::Gold->value;
        $platinum = TrophyType::Platinum->value;
        $obtainableStatus = TrophyMetaStatus::Obtainable->value;

        $groups = $this->database->prepare(sprintf(
            <<<'SQL'
            SELECT DISTINCT
                parent_group_id
            FROM
                trophy_merge
            WHERE
                parent_np_communication_id = :parent_np_communication_id
                AND child_np_communication_id IN (%s)
SQL
            ,
            $childListSql
        ));
        $groups->bindValue(':parent_np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
        $this->bindChildIds($groups, $childNpCommunicationIds);
        $groups->execute();

        $accountFilterSql = $accountRange === null
            ? ''
            : ' AND account_id BETWEEN :account_from AND :account_to';

        while ($group = $groups->fetch(PDO::FETCH_ASSOC)) {
            // Only players of the given child titles (optionally one account batch) are recalculated.
            $mergeSql = sprintf(
                <<<SQL
                INSERT INTO trophy_group_player(
                    np_communication_id,
                    group_id,
                    account_id,
                    bronze,
                    silver,
                    gold,
                    platinum,
                    progress
                ) WITH tg AS(
                    SELECT
                        platinum,
                        bronze * 15 + silver * 30 + gold * 90 AS max_score
                    FROM
                        trophy_group
                    WHERE
                        np_communication_id = :np_communication_id AND group_id = :group_id
                ),
                accounts AS(
                    SELECT DISTINCT
                        account_id
                    FROM
                        trophy_title_player
                    WHERE
                        np_communication_id IN (%s)%s
                ),
                player AS(
                    SELECT
                        te.account_id,
                        SUM(t.type = '{$bronze}') AS bronze,
                        SUM(t.type = '{$silver}') AS silver,
                        SUM(t.type = '{$gold}') AS gold,
                        SUM(t.type = '{$platinum}') AS platinum,
                        SUM(t.type = '{$bronze}') * 15
                            + SUM(t.type = '{$silver}') * 30
                            + SUM(t.type = '{$gold}') * 90 AS score
                    FROM
                        accounts a
                    JOIN trophy t ON
                        t.np_communication_id = :np_communication_id
                        AND t.group_id = :group_id
                    JOIN trophy_earned te ON
                        te.trophy_id = t.id
                        AND te.account_id = a.account_id
                        AND te.earned = 1
                    JOIN trophy_meta tm ON tm.trophy_id = t.id AND tm.status = {$obtainableStatus}
                    GROUP BY
                        te.account_id
                )
                SELECT
                    *
                FROM
                    (
                    SELECT
                        :np_communication_id,
                        :group_id,
                        player.account_id,
                        player.bronze,
                        player.silver,
                        player.gold,
                        player.platinum,
                        IF(
                            tg.max_score = 0,
                            100,
                            IF(
                                player.score = 0,
                                0,
                                IFNULL(
                                    GREATEST(
                                        FLOOR(
                                            IF(
                                                (player.score / tg.max_score) * 100 = 100
                                                    AND tg.platinum = 1
                                                    AND player.platinum = 0,
                                                99,
                                                (player.score / tg.max_score) * 100
                                            )
                                        ),
                                        1
                                    ),
                                    0
                                )
                            )
                        ) AS progress
                    FROM
                        tg,
                        player
                ) AS NEW
                ON DUPLICATE KEY
                UPDATE
                    bronze = NEW.bronze,
                    silver = NEW.silver,
                    gold = NEW.gold,
                    platinum = NEW.platinum,
                    progress = NEW.progress
SQL
                ,
                $childListSql,
                $accountFilterSql
            );
            $query = $this->database->prepare($mergeSql);
            $query->bindValue(':np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
            $query->bindValue(':group_id', $group['parent_group_id'], PDO::PARAM_STR);
            $this->bindChildIds($query, $childNpCommunicationIds);
            $this->bindAccountRange($query, $accountRange);
            $query->execute();

            $zeroProgressSql = sprintf(
                <<<'SQL'
                INSERT IGNORE
                INTO trophy_group_player(
                    np_communication_id,
                    group_id,
                    account_id,
                    bronze,
                    silver,
                    gold,
                    platinum,
                    progress
                ) WITH player AS(
                    SELECT
                        account_id
                    FROM
                        trophy_group_player tgp
                    WHERE
                        tgp.bronze = 0
                        AND tgp.silver = 0
                        AND tgp.gold = 0
                        AND tgp.platinum = 0
                        AND tgp.progress = 0
                        AND tgp.np_communication_id IN (%s)
                        AND tgp.group_id = :group_id%s
                )
                SELECT
                    :np_communication_id,
                    :group_id,
                    player.account_id,
                    0,
                    0,
                    0,
                    0,
                    0
                FROM
                    player
SQL
                ,
                $childListSql,
                $accountRange === null ? '' : ' AND tgp.account_id BETWEEN :account_from AND :account_to'
            );
            $query = $this->database->prepare($zeroProgressSql);
            $query->bindValue(':np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
            $query->bindValue(':group_id', $group['parent_group_id'], PDO::PARAM_STR);
            $this->bindChildIds($query, $childNpCommunicationIds);
            $this->bindAccountRange($query, $accountRange);
            $query->execute();
        }
    }

    /**
     * Recalculates trophy_title_player rows of the merge parent for players of the given children.
     *
     * Expects recalculateGroupPlayer() to have run for the same players first. Pass an account
     * range to limit the work to one batch of players.
     *
     * @param list<string> $childNpCommunicationIds
     */
    public function recalculateTitlePlayer(
        string $parentNpCommunicationId,
        array $childNpCommunicationIds,
        ?TrophyMergeAccountRange $accountRange = null,
    ): void {
        if ($childNpCommunicationIds === []) {
            throw new RuntimeException('Unable to locate child trophy titles.');
        }

        $childPlaceholders = [];
        foreach (array_keys($childNpCommunicationIds) as $index) {
            $childPlaceholders[] = ':child_np_' . $index;
        }
        $childListSql = implode(', ', $childPlaceholders);
        $accountFilterSql = $accountRange === null
            ? ''
            : ' AND ttp.account_id BETWEEN :account_from AND :account_to';

        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                platinum,
                bronze * 15 + silver * 30 + gold * 90 AS max_score
            FROM
                trophy_title
            WHERE
                np_communication_id = :np_communication_id
SQL
        );
        $query->bindValue(':np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $trophyTitle = $query->fetch(PDO::FETCH_ASSOC);

        if ($trophyTitle === false) {
            throw new RuntimeException('Unable to load trophy title data.');
        }

        $playerInsertSql = sprintf(
            <<<'SQL'
            INSERT INTO trophy_title_player(
                np_communication_id,
                account_id,
                bronze,
                silver,
                gold,
                platinum,
                progress,
                last_updated_date
            ) WITH child_players AS(
                SELECT
                    ttp.account_id,
                    MAX(ttp.last_updated_date) AS last_updated_date
                FROM
                    trophy_title_player ttp
                WHERE
                    ttp.np_communication_id IN (%s)%s
                GROUP BY
                    ttp.account_id
            ),
            player AS(
                SELECT
                    tgp.account_id,
                    SUM(tgp.bronze) AS bronze,
                    SUM(tgp.silver) AS silver,
                    SUM(tgp.gold) AS gold,
                    SUM(tgp.platinum) AS platinum,
                    SUM(tgp.bronze) * 15 + SUM(tgp.silver) * 30 + SUM(tgp.gold) * 90 AS score,
                    child_players.last_updated_date
                FROM
                    trophy_group_player tgp
                JOIN child_players ON child_players.account_id = tgp.account_id
                WHERE
                    tgp.np_communication_id = :np_communication_id
                GROUP BY
                    tgp.account_id,
                    child_players.last_updated_date
            )
            SELECT
                *
            FROM
                (
                SELECT
                    :np_communication_id,
                    player.account_id,
                    player.bronze,
                    player.silver,
                    player.gold,
                    player.platinum,
                    CASE
                        WHEN :max_score = 0 THEN 100
                        WHEN player.score = 0 THEN 0
                        ELSE IFNULL(
                            GREATEST(
                                FLOOR(
                                    IF(
                                        (player.score / :max_score) * 100 = 100
                                            AND :platinum = 1
                                            AND player.platinum = 0,
                                        99,
                                        (player.score / :max_score) * 100
                                    )
                                ),
                                1
                            ),
                            0
                        )
                    END AS progress,
                    player.last_updated_date
                FROM
                    player
            ) AS NEW
            ON DUPLICATE KEY
            UPDATE
                bronze = NEW.bronze,
                silver = NEW.silver,
                gold = NEW.gold,
                platinum = NEW.platinum,
                progress = NEW.progress,
                last_updated_date = IF(
                    NEW.last_updated_date > trophy_title_player.last_updated_date,
                    NEW.last_updated_date,
                    trophy_title_player.last_updated_date
                )
SQL
            ,
            $childListSql,
            $accountFilterSql
        );
        $query = $this->database->prepare($playerInsertSql);
        $query->bindValue(':np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':max_score', $trophyTitle['max_score'], PDO::PARAM_INT);
        $query->bindValue(':platinum', $trophyTitle['platinum'], PDO::PARAM_INT);
        $this->bindChildIds($query, $childNpCommunicationIds);
        $this->bindAccountRange($query, $accountRange);
        $query->execute();

        $playerZeroSql = sprintf(
            <<<'SQL'
            INSERT IGNORE
            INTO trophy_title_player(
                np_communication_id,
                account_id,
                bronze,
                silver,
                gold,
                platinum,
                progress,
                last_updated_date
            ) WITH player AS(
                SELECT
                    ttp.account_id,
                    MAX(ttp.last_updated_date) AS last_updated_date,
                    SUM(ttp.bronze + ttp.silver + ttp.gold + ttp.platinum) AS trophy_total
                FROM
                    trophy_title_player ttp
                WHERE
                    ttp.np_communication_id IN (%s)%s
                GROUP BY
                    ttp.account_id
                HAVING
                    trophy_total = 0
            )
            SELECT
                :np_communication_id,
                player.account_id,
                0,
                0,
                0,
                0,
                0,
                player.last_updated_date
            FROM
                player
SQL
            ,
            $childListSql,
            $accountFilterSql
        );
        $query = $this->database->prepare($playerZeroSql);
        $query->bindValue(':np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
        $this->bindChildIds($query, $childNpCommunicationIds);
        $this->bindAccountRange($query, $accountRange);
        $query->execute();

        $this->refreshTrophyDates($parentNpCommunicationId, $childListSql, $childNpCommunicationIds, $accountRange);
    }

    /**
     * Stores the first and last earned trophy date of the merge parent for players of the given children.
     *
     * @param list<string> $childNpCommunicationIds
     */
    private function refreshTrophyDates(
        string $parentNpCommunicationId,
        string $childListSql,
        array $childNpCommunicationIds,
        ?TrophyMergeAccountRange $accountRange,
    ): void {
        $accountFilterSql = $accountRange === null
            ? ''
            : ' AND child.account_id BETWEEN :account_from AND :account_to';
        $earnedDateSql = <<<'SQL'
            SELECT %s(te.earned_date)
                FROM trophy t
                JOIN trophy_earned te ON te.trophy_id = t.id
                WHERE t.np_communication_id = trophy_title_player.np_communication_id
                    AND te.account_id = trophy_title_player.account_id
                    AND te.earned = 1
            SQL;

        // The derived table keeps MySQL from reading the table that is being updated (error 1093).
        $query = $this->database->prepare(sprintf(
            <<<'SQL'
            UPDATE trophy_title_player
            SET first_trophy_date = (%s),
                last_trophy_date = (%s)
            WHERE np_communication_id = :np_communication_id
                AND account_id IN (
                    SELECT account_id FROM (
                        SELECT DISTINCT child.account_id
                        FROM trophy_title_player child
                        WHERE child.np_communication_id IN (%s)%s
                    ) AS child_accounts
                )
            SQL,
            sprintf($earnedDateSql, 'MIN'),
            sprintf($earnedDateSql, 'MAX'),
            $childListSql,
            $accountFilterSql
        ));
        $query->bindValue(':np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
        $this->bindChildIds($query, $childNpCommunicationIds);
        $this->bindAccountRange($query, $accountRange);
        $query->execute();
    }

    /**
     * @param list<string> $childNpCommunicationIds
     */
    private function bindChildIds(PDOStatement $statement, array $childNpCommunicationIds): void
    {
        foreach ($childNpCommunicationIds as $index => $childNpCommunicationId) {
            $statement->bindValue(':child_np_' . $index, $childNpCommunicationId, PDO::PARAM_STR);
        }
    }

    private function bindAccountRange(PDOStatement $statement, ?TrophyMergeAccountRange $accountRange): void
    {
        if ($accountRange === null) {
            return;
        }

        $statement->bindValue(':account_from', $accountRange->firstAccountId, PDO::PARAM_INT);
        $statement->bindValue(':account_to', $accountRange->lastAccountId, PDO::PARAM_INT);
    }
}
