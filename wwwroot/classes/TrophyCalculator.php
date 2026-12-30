<?php

declare(strict_types=1);

namespace PSN100;

use Closure;
use PDO;
use PDOStatement;

/**
 * Keeps the stored trophy totals in line with the trophies. trophy_group and trophy_title hold what
 * there is to earn, and trophy_title_player what each player has earned of it. No other class
 * calculates them.
 *
 * Everything is counted again from the trophies, so every method can be repeated at any time. The
 * counting is separate from the saving on purpose: in one INSERT ... SELECT, MySQL locks the rows it
 * reads, and the scan workers would wait for the jobs that update the rarity of every trophy.
 */
final readonly class TrophyCalculator
{
    private const int PLAYERS_PER_STATEMENT = 1000;

    /**
     * Account ids and dates as a table. The typed column keeps ids above PHP_INT_MAX exact.
     */
    private const string PLAYERS_TABLE = "JSON_TABLE(:players, '$[*]' COLUMNS ("
        . "account_id BIGINT UNSIGNED PATH '$[0]', "
        . "last_updated_date DATETIME PATH '$[1]'"
        . ')) AS players';

    private const string TITLE_COUNTS_TABLE =
        '(SELECT :bronze AS bronze, :silver AS silver, :gold AS gold, :platinum AS platinum) AS tt';

    private const string GIVEN_DATE = 'new.last_updated_date';

    private const string LATEST_DATE = 'GREATEST(trophy_title_player.last_updated_date, new.last_updated_date)';

    public function __construct(private PDO $database)
    {
    }

    /**
     * After a player's trophies in a title have been saved: recalculates the title and what the
     * player has earned of it, and the same for the merged titles it is a part of.
     */
    public function recalculateScannedTitle(
        string $npCommunicationId,
        string $accountId,
        string $lastUpdatedDate,
    ): void {
        $parents = $this->fetchMergeParents($npCommunicationId);

        foreach ([...$parents, $npCommunicationId] as $title) {
            $this->recalculateTitle($title);
        }

        // The title gets exactly the date Sony gave, because that date tells the next scan that the title is
        // done. After an interruption the next scan starts over with this title.
        $this->saveScannedPlayer(
            [...array_fill_keys($parents, self::LATEST_DATE), $npCommunicationId => self::GIVEN_DATE],
            $accountId,
            $lastUpdatedDate
        );

        // A merge that came in between has not seen the row that was just saved.
        $newParents = array_diff($this->fetchMergeParents($npCommunicationId), $parents);
        $this->saveScannedPlayer(array_fill_keys($newParents, self::LATEST_DATE), $accountId, $lastUpdatedDate);
    }

    /**
     * After a title has been merged into another: recalculates the merged title, and what every
     * player of the child has earned of it.
     *
     * @param (Closure(int, int): void)|null $onProgress receives the number of players done and in total
     */
    public function recalculateMergedTitle(
        string $parentNpCommunicationId,
        string $childNpCommunicationId,
        ?Closure $onProgress = null,
    ): void {
        $this->recalculateTitle($parentNpCommunicationId);

        // FOR SHARE includes players that were added after the transaction of the merge began.
        $query = $this->database->prepare(
            'SELECT account_id, last_updated_date
            FROM trophy_title_player
            WHERE np_communication_id = :np_communication_id
            FOR SHARE'
        );
        $query->bindValue(':np_communication_id', $childNpCommunicationId, PDO::PARAM_STR);
        $query->execute();

        /** @var array<int|string, string> $players */
        $players = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->savePlayers($parentNpCommunicationId, $players, self::LATEST_DATE, $onProgress);
    }

    /**
     * After a player has deleted one of the titles in a merged title: recalculates what they have earned
     * of the merged title, with exactly the given date.
     */
    public function recalculatePlayer(string $npCommunicationId, string $accountId, string $lastUpdatedDate): void
    {
        $this->saveScannedPlayer([$npCommunicationId => self::GIVEN_DATE], $accountId, $lastUpdatedDate);
    }

    /**
     * After trophies in a title have changed type, or become obtainable or unobtainable: recalculates the
     * title, and what the players who have earned any of them have earned of it.
     *
     * @param list<int> $trophyIds
     */
    public function recalculateChangedTrophies(string $npCommunicationId, array $trophyIds): void
    {
        $this->recalculateTitle($npCommunicationId);

        if ($trophyIds === []) {
            return;
        }

        $trophyIdPlaceholders = implode(', ', array_fill(0, count($trophyIds), '?'));

        // FOR SHARE includes players that were added after the transaction began.
        $query = $this->database->prepare(
            <<<SQL
            SELECT DISTINCT ttp.account_id, ttp.last_updated_date
            FROM trophy_earned te
            JOIN trophy_title_player ttp ON ttp.np_communication_id = ? AND ttp.account_id = te.account_id
            WHERE te.trophy_id IN ({$trophyIdPlaceholders})
                AND te.earned = 1
            FOR SHARE OF ttp
            SQL
        );
        $query->execute([$npCommunicationId, ...$trophyIds]);

        /** @var array<int|string, string> $players */
        $players = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->savePlayers($npCommunicationId, $players, self::LATEST_DATE);
    }

    /**
     * Counts what there is to earn in a title and its groups. A player's progress is a share of that,
     * so when the title has changed, the progress of all its players is recalculated as well.
     */
    public function recalculateTitle(string $npCommunicationId): void
    {
        // Read before the trophies are counted, so that a change in between can't be overwritten with older counts.
        $savedCounts = $this->fetchTitleCounts($npCommunicationId);
        $counts = $this->recalculateGroups($npCommunicationId);

        if ($counts->equals($savedCounts)) {
            return;
        }

        // The title is saved last. After an interruption, the next call finds the same difference.
        $this->saveProgress($npCommunicationId, $counts);

        $query = $this->database->prepare(
            'UPDATE trophy_title
            SET bronze = :bronze, silver = :silver, gold = :gold, platinum = :platinum
            WHERE np_communication_id = :np_communication_id'
        );
        $this->bindCounts($query, $counts);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Recalculates every player's progress in a title, also when the title has not changed.
     */
    public function recalculateProgress(string $npCommunicationId): void
    {
        $this->saveProgress($npCommunicationId, $this->fetchTitleCounts($npCommunicationId));
    }

    private function recalculateGroups(string $npCommunicationId): TrophyCounts
    {
        $countsPerType = TrophyTotalsSql::countsPerType();

        $query = $this->database->prepare(
            <<<SQL
            SELECT
                tg.group_id,
                tg.bronze AS stored_bronze,
                tg.silver AS stored_silver,
                tg.gold AS stored_gold,
                tg.platinum AS stored_platinum,
                {$countsPerType}
            FROM trophy_group tg
            LEFT JOIN trophy t ON t.np_communication_id = tg.np_communication_id AND t.group_id = tg.group_id
            LEFT JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE tg.np_communication_id = :np_communication_id
            GROUP BY tg.group_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $total = new TrophyCounts();

        /** @var array<string, int|string> $group */
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $group) {
            $counts = TrophyCounts::fromRow($group);
            $total = $total->plus($counts);

            if ($counts->equals(TrophyCounts::fromRow($group, 'stored_'))) {
                continue;
            }

            $update = $this->database->prepare(
                'UPDATE trophy_group
                SET bronze = :bronze, silver = :silver, gold = :gold, platinum = :platinum
                WHERE np_communication_id = :np_communication_id AND group_id = :group_id'
            );
            $this->bindCounts($update, $counts);
            $update->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
            $update->bindValue(':group_id', $group['group_id'], PDO::PARAM_STR);
            $update->execute();
        }

        return $total;
    }

    private function fetchTitleCounts(string $npCommunicationId): TrophyCounts
    {
        $query = $this->database->prepare(
            'SELECT bronze, silver, gold, platinum FROM trophy_title WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
        $row = $query->fetch(PDO::FETCH_ASSOC);

        return TrophyCounts::fromRow(is_array($row) ? $row : []);
    }

    /**
     * Finds the players whose progress is no longer right first, so that only their rows are locked.
     */
    private function saveProgress(string $npCommunicationId, TrophyCounts $title): void
    {
        $progress = TrophyTotalsSql::PROGRESS;
        $titleCountsTable = self::TITLE_COUNTS_TABLE;
        $playersTable = self::PLAYERS_TABLE;

        $query = $this->database->prepare(
            <<<SQL
            SELECT ttp.account_id
            FROM trophy_title_player ttp
            CROSS JOIN {$titleCountsTable}
            WHERE ttp.np_communication_id = :np_communication_id
                AND ttp.progress <> {$progress}
            ORDER BY ttp.account_id
            SQL
        );
        $this->bindCounts($query, $title);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $update = $this->database->prepare(
            <<<SQL
            UPDATE {$playersTable}
            JOIN trophy_title_player ttp ON ttp.account_id = players.account_id
            CROSS JOIN {$titleCountsTable}
            SET ttp.progress = {$progress}
            WHERE ttp.np_communication_id = :np_communication_id
            SQL
        );
        $this->bindCounts($update, $title);
        $update->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);

        /** @var list<int|string> $accountIds */
        $accountIds = $query->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_chunk($accountIds, self::PLAYERS_PER_STATEMENT) as $batch) {
            $players = array_map(static fn (int|string $accountId): array => [$accountId], $batch);
            $update->bindValue(':players', json_encode($players, JSON_THROW_ON_ERROR), PDO::PARAM_STR);
            $update->execute();
        }
    }

    /**
     * Saves what one player has earned of titles that belong together, all or nothing.
     *
     * A merge begins with a lock on the merged title, see MergedGames::claim(). It has to wait until the player's
     * trophies there are counted and the result is saved. Otherwise it could change them in between, and the old
     * numbers would be saved last.
     *
     * @param array<string, string> $dates GIVEN_DATE or LATEST_DATE by title
     */
    private function saveScannedPlayer(array $dates, string $accountId, string $lastUpdatedDate): void
    {
        if ($dates === []) {
            return;
        }

        DatabaseTransaction::run($this->database, function () use ($dates, $accountId, $lastUpdatedDate): void {
            $this->waitForMerges(array_filter(array_keys($dates), MergeNpCommunicationId::matches(...)));

            foreach ($dates as $npCommunicationId => $date) {
                $this->savePlayers($npCommunicationId, [$accountId => $lastUpdatedDate], $date);
            }
        });
    }

    /**
     * @param array<int, string> $mergedTitles
     */
    private function waitForMerges(array $mergedTitles): void
    {
        if ($mergedTitles === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($mergedTitles), '?'));
        $query = $this->database->prepare(
            "SELECT np_communication_id
            FROM trophy_title_meta
            WHERE np_communication_id IN ({$placeholders})
            ORDER BY np_communication_id
            FOR SHARE"
        );
        $query->execute(array_values($mergedTitles));
        $query->fetchAll();
    }

    /**
     * Counts what the given players have earned in a title. The first and last trophy dates also
     * include unobtainable trophies: the player did earn them.
     *
     * @param array<int|string, string> $players last updated dates by account id
     * @param (Closure(int, int): void)|null $onProgress receives the number of players done and in total
     */
    private function savePlayers(
        string $npCommunicationId,
        array $players,
        string $lastUpdatedDate,
        ?Closure $onProgress = null,
    ): void {
        $countsPerType = TrophyTotalsSql::countsPerType('te.earned = 1');
        $progress = TrophyTotalsSql::PROGRESS;
        $playersTable = self::PLAYERS_TABLE;

        // FOR SHARE lets a merge see what the scans have saved since its transaction began.
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                tt.np_communication_id,
                ttp.account_id,
                ttp.bronze,
                ttp.silver,
                ttp.gold,
                ttp.platinum,
                {$progress},
                ttp.last_updated_date,
                ttp.first_trophy_date,
                ttp.last_trophy_date
            FROM (
                SELECT
                    players.account_id,
                    players.last_updated_date,
                    {$countsPerType},
                    MIN(te.earned_date) AS first_trophy_date,
                    MAX(te.earned_date) AS last_trophy_date
                FROM {$playersTable}
                LEFT JOIN trophy t ON t.np_communication_id = :np_communication_id
                LEFT JOIN trophy_meta tm ON tm.trophy_id = t.id
                LEFT JOIN trophy_earned te ON te.trophy_id = t.id
                    AND te.account_id = players.account_id
                    AND te.earned = 1
                GROUP BY players.account_id, players.last_updated_date
                FOR SHARE OF te
            ) AS ttp
            JOIN trophy_title tt ON tt.np_communication_id = :np_communication_id
            ORDER BY ttp.account_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $completed = 0;

        foreach (array_chunk($players, self::PLAYERS_PER_STATEMENT, true) as $batch) {
            $batchPlayers = array_map(null, array_keys($batch), array_values($batch));
            $query->bindValue(':players', json_encode($batchPlayers, JSON_THROW_ON_ERROR), PDO::PARAM_STR);
            $query->execute();

            /** @var list<list<int|string|null>> $rows */
            $rows = $query->fetchAll(PDO::FETCH_NUM);

            if ($rows !== []) {
                $this->insertPlayers($rows, $lastUpdatedDate);
            }

            $completed += count($batch);

            if ($onProgress !== null) {
                $onProgress($completed, count($players));
            }
        }
    }

    /**
     * @param non-empty-list<list<int|string|null>> $rows
     */
    private function insertPlayers(array $rows, string $lastUpdatedDate): void
    {
        $placeholders = implode(', ', array_fill(0, count($rows), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'));

        $query = $this->database->prepare(
            <<<SQL
            INSERT INTO trophy_title_player (
                np_communication_id,
                account_id,
                bronze,
                silver,
                gold,
                platinum,
                progress,
                last_updated_date,
                first_trophy_date,
                last_trophy_date
            )
            VALUES {$placeholders} AS new
            ON DUPLICATE KEY UPDATE
                bronze = new.bronze,
                silver = new.silver,
                gold = new.gold,
                platinum = new.platinum,
                progress = new.progress,
                last_updated_date = {$lastUpdatedDate},
                first_trophy_date = new.first_trophy_date,
                last_trophy_date = new.last_trophy_date
            SQL
        );
        $query->execute(array_merge(...$rows));
    }

    /**
     * @return list<string>
     */
    private function fetchMergeParents(string $npCommunicationId): array
    {
        $query = $this->database->prepare(
            'SELECT DISTINCT parent_np_communication_id
            FROM trophy_merge
            WHERE child_np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        /** @var list<string> $parents */
        $parents = $query->fetchAll(PDO::FETCH_COLUMN);

        return $parents;
    }

    private function bindCounts(PDOStatement $statement, TrophyCounts $counts): void
    {
        $statement->bindValue(':bronze', $counts->bronze, PDO::PARAM_INT);
        $statement->bindValue(':silver', $counts->silver, PDO::PARAM_INT);
        $statement->bindValue(':gold', $counts->gold, PDO::PARAM_INT);
        $statement->bindValue(':platinum', $counts->platinum, PDO::PARAM_INT);
    }
}
