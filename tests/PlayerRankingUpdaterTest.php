<?php

declare(strict_types=1);

use PSN100\Cron\PlayerRankingUpdater;
use PSN100\Psn100Logger;

require_once __DIR__ . '/TestCase.php';

final class PlayerRankingUpdaterTest extends TestCase
{
    public function testRecalculateRanksActivePlayersAndWritesOnlyWhatChanged(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase();
        $updater = new PlayerRankingUpdater($database);
        $updater->recalculate();

        $rows = 'SELECT account_id, ranking, ranking_country, rarity_ranking FROM player_ranking ORDER BY ranking';
        $this->assertSame(
            [[1, 1, 1, 3], [2, 2, 1, 2], [3, 3, 2, 1]],
            $database->query($rows)->fetchAll(PDO::FETCH_NUM)
        );

        // Player 2 becomes private and player 4 becomes active in last place; player 1 is unaffected.
        $database->exec('CREATE TABLE written (account_id INTEGER)');
        $database->exec(
            'CREATE TRIGGER ranking_written AFTER INSERT ON player_ranking
            BEGIN INSERT INTO written VALUES (NEW.account_id); END'
        );
        $database->exec('UPDATE player SET status = 3 WHERE account_id = 2');
        $database->exec('UPDATE player SET status = 0 WHERE account_id = 4');
        $updater->recalculate();

        $this->assertSame(
            [[1, 1, 1, 2], [3, 2, 1, 1], [4, 3, 2, 3]],
            $database->query($rows)->fetchAll(PDO::FETCH_NUM)
        );

        $database->exec('DELETE FROM written');
        $updater->recalculate();
        $this->assertSame(0, (int) $database->query('SELECT COUNT(*) FROM written')->fetchColumn());
    }

    public function testRecalculateDropsTablesLeftByTheFormerTableSwap(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase();
        $database->exec('CREATE TABLE player_ranking_old (account_id INTEGER)');
        $database->exec("INSERT INTO information_schema.tables VALUES ('main', 'player_ranking_old')");

        (new PlayerRankingUpdater($database))->recalculate();

        $this->assertSame(
            0,
            (int) $database->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'player_ranking_old'")
                ->fetchColumn()
        );
        $this->assertSame(3, (int) $database->query('SELECT COUNT(*) FROM player_ranking')->fetchColumn());
    }

    public function testRecalculateRunsNoDdlOnPermanentTables(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase('mysql');

        (new PlayerRankingUpdater($database))->recalculate();

        foreach ($database->statements as $statement) {
            $this->assertSame(
                0,
                preg_match('/^\s*(?:RENAME|TRUNCATE|ALTER|ANALYZE|(?:CREATE|DROP)(?! TEMPORARY))\b/i', $statement),
                'A backup lock would block: ' . $statement
            );
        }
    }

    public function testFailedApplyLeavesTheRankingUntouchedAndIsRetried(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase();
        $updater = new PlayerRankingUpdater($database);
        $updater->recalculate();
        $database->exec('UPDATE player SET status = 3 WHERE account_id = 2');
        $database->remainingFailures['REPLACE INTO player_ranking'] = 1;
        $rankedWhileWaiting = null;

        (new PlayerRankingUpdater(
            $database,
            sleeper: static function (int $seconds) use ($database, &$rankedWhileWaiting): void {
                $rankedWhileWaiting = (int) $database->query('SELECT COUNT(*) FROM player_ranking')->fetchColumn();
            },
        ))->recalculate();

        $this->assertSame(3, $rankedWhileWaiting);
        $this->assertSame(2, (int) $database->query('SELECT COUNT(*) FROM player_ranking')->fetchColumn());
    }

    public function testUsesMysqlAdvisoryLock(): void
    {
        $source = file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/PlayerRankingUpdater.php');
        $this->assertTrue(is_string($source));
        $this->assertStringContainsString('SELECT GET_LOCK(:lock_name, 0)', $source);
        $this->assertStringContainsString('SELECT RELEASE_LOCK(:lock_name)', $source);
        $this->assertStringContainsString('psn100:player_ranking_recalc', $source);
    }

    public function testExecuteWithRetryHasNoMaxAttempts(): void
    {
        $source = file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/PlayerRankingUpdater.php');
        $this->assertTrue(is_string($source));
        $this->assertStringContainsString('while (true)', $source);
        $this->assertFalse(str_contains($source, 'maxAttempt'));
    }

    public function testCalculateRetryDelayUsesExponentialBackoffWithCap(): void
    {
        $updater = new PlayerRankingUpdater(
            new PDO('sqlite::memory:'),
            retryDelaySeconds: 3,
            maxRetryDelaySeconds: 60,
        );
        $method = new ReflectionMethod($updater, 'calculateRetryDelay');

        $this->assertSame(3, $method->invoke($updater, 1));
        $this->assertSame(6, $method->invoke($updater, 2));
        $this->assertSame(12, $method->invoke($updater, 3));
        $this->assertSame(60, $method->invoke($updater, 10));
    }

    public function testRecalculateRetriesUntilBuildPhaseSucceeds(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase();
        $database->remainingFailures['INSERT INTO tmp_player_ranking'] = 2;
        $logDatabase = new PDO('sqlite::memory:');
        $logDatabase->exec('CREATE TABLE log (id INTEGER PRIMARY KEY AUTOINCREMENT, message TEXT NOT NULL)');
        $logger = new Psn100Logger($logDatabase);
        $sleepCalls = [];

        $updater = new PlayerRankingUpdater(
            $database,
            retryDelaySeconds: 1,
            maxRetryDelaySeconds: 1,
            logger: $logger,
            sleeper: static function (int $seconds) use (&$sleepCalls): void {
                $sleepCalls[] = $seconds;
            },
        );

        $updater->recalculate();

        $this->assertSame([1, 1], $sleepCalls);

        $query = $logDatabase->query('SELECT message FROM log ORDER BY id');
        $this->assertTrue($query instanceof PDOStatement);
        $messages = $query->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('build failed (attempt 1)', $messages[0]);
        $this->assertStringContainsString('build failed (attempt 2)', $messages[1]);
    }

    public function testAcquireLockReturnsFalseWhenMysqlLockIsUnavailable(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase('mysql', 0);
        $updater = new PlayerRankingUpdater($database);
        $method = new ReflectionMethod($updater, 'acquireLock');

        $this->assertFalse($method->invoke($updater));
    }

    public function testAcquireLockReturnsTrueWhenMysqlLockIsAvailable(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase('mysql', 1);
        $updater = new PlayerRankingUpdater($database);
        $method = new ReflectionMethod($updater, 'acquireLock');

        $this->assertTrue($method->invoke($updater));
    }

    public function testAcquireLockThrowsWhenGetLockReturnsNull(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase('mysql', null);
        $updater = new PlayerRankingUpdater($database);
        $method = new ReflectionMethod($updater, 'acquireLock');

        try {
            $method->invoke($updater);
            $this->fail('Expected acquireLock to throw when GET_LOCK returns NULL.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Unable to acquire player ranking recalculation lock', $exception->getMessage());
        }
    }

    public function testRecalculateRetriesLockAcquisitionWhenGetLockReturnsNull(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase('mysql', 1, 2);
        $logDatabase = new PDO('sqlite::memory:');
        $logDatabase->exec('CREATE TABLE log (id INTEGER PRIMARY KEY AUTOINCREMENT, message TEXT NOT NULL)');
        $logger = new Psn100Logger($logDatabase);
        $sleepCalls = [];

        $updater = new PlayerRankingUpdater(
            $database,
            retryDelaySeconds: 1,
            maxRetryDelaySeconds: 1,
            logger: $logger,
            sleeper: static function (int $seconds) use (&$sleepCalls): void {
                $sleepCalls[] = $seconds;
            },
        );

        $updater->recalculate();

        $this->assertSame([1, 1], $sleepCalls);

        $messages = $logDatabase->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('lock acquisition failed (attempt 1)', $messages[0]);
        $this->assertStringContainsString('lock acquisition failed (attempt 2)', $messages[1]);
    }

    public function testRecalculateContinuesRetryingWhenDatabaseLoggingFails(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase();
        $database->remainingFailures['INSERT INTO tmp_player_ranking'] = 2;
        $logDatabase = new PlayerRankingUpdaterFailingLogDatabase();
        $logger = new Psn100Logger($logDatabase);
        $sleepCalls = [];

        $updater = new PlayerRankingUpdater(
            $database,
            retryDelaySeconds: 1,
            maxRetryDelaySeconds: 1,
            logger: $logger,
            sleeper: static function (int $seconds) use (&$sleepCalls): void {
                $sleepCalls[] = $seconds;
            },
        );

        $updater->recalculate();

        $this->assertSame([1, 1], $sleepCalls);
    }

    public function testRecalculateSkipsWhenLockIsAlreadyHeld(): void
    {
        $database = new PlayerRankingUpdaterSqliteTestDatabase('mysql', 0);
        $logDatabase = new PDO('sqlite::memory:');
        $logDatabase->exec('CREATE TABLE log (id INTEGER PRIMARY KEY AUTOINCREMENT, message TEXT NOT NULL)');
        $logger = new Psn100Logger($logDatabase);

        $updater = new PlayerRankingUpdater(
            $database,
            logger: $logger,
            sleeper: static function (int $seconds): void {
                throw new RuntimeException('Should not sleep when lock is unavailable.');
            },
        );

        $updater->recalculate();

        $query = $logDatabase->query('SELECT message FROM log ORDER BY id');
        $this->assertTrue($query instanceof PDOStatement);
        $messages = $query->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('skipped because another run is in progress', $messages[0]);
        $this->assertSame(['SELECT GET_LOCK(:lock_name, 0)'], $database->statements);
    }

}

final class PlayerRankingUpdaterFailingLogDatabase extends PDO
{
    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('Simulated log insert failure.');
    }
}

final class PlayerRankingUpdaterLockTestStatement extends PDOStatement
{
    public function __construct(private readonly mixed $lockResult)
    {
    }

    public function bindValue($param, $value, $type = PDO::PARAM_STR): bool
    {
        return true;
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->lockResult;
    }
}

/**
 * SQLite database with the tables the updater needs. It answers the MySQL lock functions and
 * can fail chosen statements a number of times.
 */
final class PlayerRankingUpdaterSqliteTestDatabase extends PDO
{
    /** @var list<string> */
    public array $statements = [];

    /** @var array<string, int> Statement prefix => failures left. */
    public array $remainingFailures = [];

    public function __construct(
        private readonly string $driverName = 'sqlite',
        private readonly mixed $lockResult = 1,
        private int $nullLockResults = 0,
    ) {
        parent::__construct('sqlite::memory:');
        parent::exec(
            <<<'SQL'
            CREATE TABLE player (
                account_id INTEGER PRIMARY KEY, country TEXT, status INTEGER, points INTEGER, platinum INTEGER,
                gold INTEGER, silver INTEGER, rarity_points INTEGER, in_game_rarity_points INTEGER
            );
            INSERT INTO player VALUES
                (1, 'se', 0, 300, 1, 1, 1, 10, 10),
                (2, 'us', 0, 200, 1, 1, 1, 20, 10),
                (3, 'us', 0, 100, 1, 1, 1, 30, 10),
                (4, 'us', 99, 50, 1, 1, 1, 5, 10);
            CREATE TABLE player_ranking (
                account_id INTEGER PRIMARY KEY, ranking INTEGER, ranking_country INTEGER, rarity_ranking INTEGER,
                rarity_ranking_country INTEGER, in_game_rarity_ranking INTEGER, in_game_rarity_ranking_country INTEGER
            );
            ATTACH ':memory:' AS information_schema;
            CREATE TABLE information_schema.tables (table_schema TEXT, table_name TEXT);
            SQL
        );
    }

    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? $this->driverName : parent::getAttribute($attribute);
    }

    public function exec(string $statement): int|false
    {
        $this->statements[] = $statement;

        foreach ($this->remainingFailures as $prefix => $failuresLeft) {
            if ($failuresLeft > 0 && str_starts_with(ltrim($statement), $prefix)) {
                $this->remainingFailures[$prefix]--;

                throw new RuntimeException('Simulated failure.');
            }
        }

        if (str_starts_with($statement, 'SET SESSION')) {
            return 0;
        }

        return parent::exec(str_replace('DROP TEMPORARY TABLE', 'DROP TABLE', $statement));
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->statements[] = $query;

        if (str_contains($query, 'GET_LOCK')) {
            return new PlayerRankingUpdaterLockTestStatement(
                $this->nullLockResults-- > 0 ? null : $this->lockResult
            );
        }

        if (str_contains($query, 'RELEASE_LOCK')) {
            return new PlayerRankingUpdaterLockTestStatement(1);
        }

        return parent::prepare(str_replace('DATABASE()', "'main'", $query), $options);
    }
}
