<?php

declare(strict_types=1);

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

/**
 * Runs a cron job on a connection of its own, as cron does. $this->database is then everybody else: the scans, the
 * visitors and the backup.
 */
abstract class CronJobTestCase extends MysqlTestCase
{
    protected MysqlTrophyFixture $fixture;

    protected InterruptedPdo $jobDatabase;

    /** @var list<int> */
    protected array $pauses = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->jobDatabase = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $this->jobDatabase->exec('SET SESSION innodb_lock_wait_timeout = 1, lock_wait_timeout = 1');
        $this->pauses = [];
    }

    #[\Override]
    protected function tearDown(): void
    {
        if ($this->database->inTransaction()) {
            $this->database->rollBack();
        }
    }

    /**
     * Adds players with the ids 1, 2, 3 and so on, who have the same rank as their id.
     */
    protected function addRankedPlayers(int $number): void
    {
        $this->fixture->execute(
            "INSERT INTO player (account_id, online_id, country, plus, about_me, status)
            WITH RECURSIVE numbers AS (
                SELECT 1 AS id UNION ALL SELECT id + 1 FROM numbers WHERE id < ?
            )
            SELECT id, CONCAT('player-', id), 'se', 0, '', 0 FROM numbers",
            [$number]
        );
        $this->database->exec(
            'INSERT INTO player_ranking (account_id, ranking, ranking_country, rarity_ranking, rarity_ranking_country,
                in_game_rarity_ranking, in_game_rarity_ranking_country)
            SELECT account_id, account_id, 1, 1, 1, 1, 1 FROM player'
        );
    }

    /**
     * What a scan does in the way of the job, until the job has given up for the first time.
     *
     * @param \Closure(): mixed $work
     * @return \Closure(int): void what the job calls when it waits
     */
    protected function standInTheWay(\Closure $work): \Closure
    {
        $this->database->beginTransaction();
        $work();

        return function (int $seconds): void {
            $this->pauses[] = $seconds;
            $this->database->rollBack();
        };
    }

    /**
     * @return \Closure(int): void for a job that must not wait, because nothing should fail
     */
    protected function neverWait(): \Closure
    {
        return $this->allowPauses(0);
    }

    /**
     * Stops a job that keeps failing. Without that it would try for ever.
     *
     * @return \Closure(int): void what the job calls when it waits
     */
    protected function allowPauses(int $number): \Closure
    {
        return function (int $seconds) use ($number): void {
            $this->pauses[] = $seconds;

            if (count($this->pauses) > $number) {
                throw new LogicException('The job failed: ' . implode("\n", $this->fetchLog()));
            }
        };
    }

    /**
     * @return list<string>
     */
    protected function fetchLog(): array
    {
        return $this->database->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<list<int|string|null>>
     */
    protected function fetchRows(string $sql): array
    {
        return $this->database->query($sql)->fetchAll(PDO::FETCH_NUM);
    }
}
