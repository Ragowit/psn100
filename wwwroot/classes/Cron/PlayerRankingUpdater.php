<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\DatabaseConnectionLoss;
use PSN100\PlayerStatus;
use PSN100\Psn100Logger;
use RuntimeException;
use Throwable;

final readonly class PlayerRankingUpdater
{
    /** Left behind by the former build-and-rename approach if it was interrupted. */
    private const array LEGACY_TABLES = ['player_ranking_new', 'player_ranking_old'];
    private const string TOTALS_TABLE = 'player_ranking_total';
    private const string LOCK_NAME = 'psn100:player_ranking_recalc';
    private const int DEFAULT_RETRY_DELAY_SECONDS = 3;
    private const int DEFAULT_MAX_RETRY_DELAY_SECONDS = 60;
    private const \Closure DEFAULT_SLEEPER = sleep(...);
    private const string CREATE_BUILD_TABLE_QUERY = <<<'SQL'
        CREATE TEMPORARY TABLE tmp_player_ranking (
            account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            ranking MEDIUMINT UNSIGNED NOT NULL,
            ranking_country MEDIUMINT UNSIGNED NOT NULL,
            rarity_ranking MEDIUMINT UNSIGNED NOT NULL,
            rarity_ranking_country MEDIUMINT UNSIGNED NOT NULL,
            in_game_rarity_ranking MEDIUMINT UNSIGNED NOT NULL,
            in_game_rarity_ranking_country MEDIUMINT UNSIGNED NOT NULL
        )
        SQL;
    private const string DELETE_UNRANKED_QUERY = <<<'SQL'
        DELETE FROM player_ranking
        WHERE NOT EXISTS (
            SELECT 1
            FROM tmp_player_ranking n
            WHERE n.account_id = player_ranking.account_id
        )
        SQL;
    private const string REPLACE_CHANGED_QUERY = <<<'SQL'
        REPLACE INTO player_ranking (
            account_id,
            ranking,
            ranking_country,
            rarity_ranking,
            rarity_ranking_country,
            in_game_rarity_ranking,
            in_game_rarity_ranking_country
        )
        SELECT
            n.account_id,
            n.ranking,
            n.ranking_country,
            n.rarity_ranking,
            n.rarity_ranking_country,
            n.in_game_rarity_ranking,
            n.in_game_rarity_ranking_country
        FROM
            tmp_player_ranking n
            LEFT JOIN player_ranking r ON r.account_id = n.account_id
        WHERE
            r.account_id IS NULL
            OR r.ranking <> n.ranking
            OR r.ranking_country <> n.ranking_country
            OR r.rarity_ranking <> n.rarity_ranking
            OR r.rarity_ranking_country <> n.rarity_ranking_country
            OR r.in_game_rarity_ranking <> n.in_game_rarity_ranking
            OR r.in_game_rarity_ranking_country <> n.in_game_rarity_ranking_country
        SQL;
    private const string POPULATE_BUILD_TABLE_QUERY = <<<'SQL'
INSERT INTO tmp_player_ranking (
    account_id,
    ranking,
    ranking_country,
    rarity_ranking,
    rarity_ranking_country,
    in_game_rarity_ranking,
    in_game_rarity_ranking_country
)
SELECT
    account_id,
    RANK() OVER (
        ORDER BY points DESC, platinum DESC, gold DESC, silver DESC
    ) AS ranking,
    RANK() OVER (
        PARTITION BY country
        ORDER BY points DESC, platinum DESC, gold DESC, silver DESC
    ) AS ranking_country,
    RANK() OVER (
        ORDER BY `rarity_points` DESC
    ) AS rarity_ranking,
    RANK() OVER (
        PARTITION BY country
        ORDER BY `rarity_points` DESC
    ) AS rarity_ranking_country,
    RANK() OVER (
        ORDER BY `in_game_rarity_points` DESC
    ) AS in_game_rarity_ranking,
    RANK() OVER (
        PARTITION BY country
        ORDER BY `in_game_rarity_points` DESC
    ) AS in_game_rarity_ranking_country
FROM player
WHERE `status` = 
SQL . PlayerStatus::NORMAL->value;

    public function __construct(
        private PDO $database,
        private int $retryDelaySeconds = self::DEFAULT_RETRY_DELAY_SECONDS,
        private int $maxRetryDelaySeconds = self::DEFAULT_MAX_RETRY_DELAY_SECONDS,
        private ?Psn100Logger $logger = null,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
    }

    /**
     * Rank every player in a session-only table, then write just the rows that changed to
     * player_ranking in one transaction. Nothing here needs DDL on a permanent table, so a
     * running backup (LOCK INSTANCE FOR BACKUP) or a slow leaderboard query cannot hold up
     * the update, and readers never wait for a table swap.
     */
    public function recalculate(): void
    {
        if (!$this->waitForLock()) {
            $this->log('Player ranking recalculation skipped because another run is in progress.');

            return;
        }

        try {
            $this->executeWithRetry($this->buildRankings(...), 'build');
            $this->executeWithRetry($this->applyRankings(...), 'apply');
            $this->executeWithRetry($this->refreshTotals(...), 'totals');
            $this->executeWithRetry($this->dropLegacyTables(...), 'cleanup');
        } finally {
            $this->releaseLock();
        }
    }

    private function executeWithRetry(\Closure $operation, string $phase): void
    {
        $attempt = 0;

        while (true) {
            try {
                $operation();

                return;
            } catch (Throwable $exception) {
                if (DatabaseConnectionLoss::isCause($exception)) {
                    // Retrying on a dead handle can never succeed; the bootstrapper reconnects and reruns the job.
                    throw $exception;
                }

                $attempt++;
                $delay = $this->calculateRetryDelay($attempt);
                $this->log(sprintf(
                    'Player ranking %s failed (attempt %d): %s. Retrying in %d seconds.',
                    $phase,
                    $attempt,
                    $exception->getMessage(),
                    $delay
                ));
                ($this->sleeper)($delay);
            }
        }
    }

    private function calculateRetryDelay(int $attempt): int
    {
        $exponent = min($attempt - 1, 10);

        return min(
            $this->maxRetryDelaySeconds,
            $this->retryDelaySeconds * (2 ** $exponent)
        );
    }

    private function buildRankings(): void
    {
        if ($this->usesMysql()) {
            // Read the player table without locking the rows the scan workers want to update.
            $this->database->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        $this->database->exec(
            $this->usesMysql()
                ? 'DROP TEMPORARY TABLE IF EXISTS tmp_player_ranking'
                : 'DROP TABLE IF EXISTS temp.tmp_player_ranking'
        );
        $this->database->exec(self::CREATE_BUILD_TABLE_QUERY);
        $this->database->exec(self::POPULATE_BUILD_TABLE_QUERY);
    }

    private function applyRankings(): void
    {
        $this->inTransaction(function (): void {
            $this->database->exec(self::DELETE_UNRANKED_QUERY);
            $this->database->exec(self::REPLACE_CHANGED_QUERY);
        });
    }

    /**
     * Only drops tables that exist: DROP TABLE waits for a running backup even when there is
     * nothing to drop.
     */
    private function dropLegacyTables(): void
    {
        foreach (self::LEGACY_TABLES as $table) {
            if ($this->tableExists($table)) {
                $this->database->exec('DROP TABLE IF EXISTS ' . $table);
            }
        }
    }

    private function inTransaction(\Closure $operation): void
    {
        $this->database->beginTransaction();

        try {
            $operation();
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    private function tableExists(string $tableName): bool
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            SELECT
                COUNT(*)
            FROM
                information_schema.tables
            WHERE
                table_schema = DATABASE()
                AND table_name = :table_name
            SQL
        );
        $statement->bindValue(':table_name', $tableName, PDO::PARAM_STR);
        $statement->execute();

        return (int) ($statement->fetchColumn() ?? 0) > 0;
    }

    /**
     * Store the number of ranked players per country so the leaderboards can read
     * their total instead of counting every ranked player on each page view. The
     * count uses the same join and status filter as the leaderboard queries.
     * Skipped until database/player_ranking_total.sql has been applied; the
     * leaderboards count live until then.
     */
    private function refreshTotals(): void
    {
        if (!$this->tableExists(self::TOTALS_TABLE)) {
            return;
        }

        $normalStatus = PlayerStatus::NORMAL->value;
        $totalsTable = self::TOTALS_TABLE;

        $this->inTransaction(function () use ($normalStatus, $totalsTable): void {
            $this->database->exec("DELETE FROM {$totalsTable}");
            $this->database->exec(
                <<<SQL
                INSERT INTO {$totalsTable} (country, players)
                SELECT
                    p.country,
                    COUNT(*)
                FROM
                    player_ranking r
                    JOIN player p ON p.account_id = r.account_id
                WHERE
                    p.status = {$normalStatus}
                GROUP BY
                    p.country
                SQL
            );
        });
    }

    private function waitForLock(): bool
    {
        $attempt = 0;

        while (true) {
            try {
                return $this->acquireLock();
            } catch (Throwable $exception) {
                if (DatabaseConnectionLoss::isCause($exception)) {
                    // Retrying on a dead handle can never succeed; the bootstrapper reconnects and reruns the job.
                    throw $exception;
                }

                $attempt++;
                $delay = $this->calculateRetryDelay($attempt);
                $this->log(sprintf(
                    'Player ranking lock acquisition failed (attempt %d): %s. Retrying in %d seconds.',
                    $attempt,
                    $exception->getMessage(),
                    $delay
                ));
                ($this->sleeper)($delay);
            }
        }
    }

    private function acquireLock(): bool
    {
        if (!$this->usesMysql()) {
            return true;
        }

        $lockStatement = $this->database->prepare('SELECT GET_LOCK(:lock_name, 0)');
        $lockStatement->bindValue(':lock_name', self::LOCK_NAME, PDO::PARAM_STR);
        $lockStatement->execute();

        $result = $lockStatement->fetchColumn();
        if ($result === null || $result === false) {
            throw new RuntimeException('Unable to acquire player ranking recalculation lock.');
        }

        if ((string) $result === '1') {
            return true;
        }

        if ((string) $result === '0') {
            return false;
        }

        throw new RuntimeException(sprintf(
            'Unexpected GET_LOCK result for player ranking recalculation: %s',
            var_export($result, true)
        ));
    }

    private function releaseLock(): void
    {
        if (!$this->usesMysql()) {
            return;
        }

        $releaseStatement = $this->database->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $releaseStatement->bindValue(':lock_name', self::LOCK_NAME, PDO::PARAM_STR);
        $releaseStatement->execute();
    }

    private function usesMysql(): bool
    {
        return $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    private function log(string $message): void
    {
        if ($this->logger !== null) {
            try {
                $this->logger->log($message);

                return;
            } catch (Throwable) {
                // Keep retrying even when the database logger is unavailable.
            }
        }

        error_log($message);
    }
}
