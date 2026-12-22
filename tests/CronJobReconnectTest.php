<?php

declare(strict_types=1);

use PSN100\Cron\CronJobBootstrapper;
use PSN100\Cron\CronJobInterface;
use PSN100\Cron\DailyCronJob;
use PSN100\Cron\HourlyCronJob;
use PSN100\Cron\PlayerRankingCronJob;
use PSN100\Cron\PlayerRankingUpdater;
use PSN100\Cron\WeeklyCronJob;
use PSN100\DatabaseConnectionLoss;

require_once __DIR__ . '/TestCase.php';

final class CronJobReconnectTest extends TestCase
{
    private string $projectRoot = '';

    private string|false $originalErrorLog = false;

    protected function setUp(): void
    {
        $this->projectRoot = sys_get_temp_dir() . '/psn100-reconnect-' . bin2hex(random_bytes(6));
        mkdir($this->projectRoot);
        file_put_contents(
            $this->projectRoot . '/init.php',
            '<?php $database = new ReconnectTestDeadDatabase();'
        );
        $this->originalErrorLog = ini_set('error_log', $this->projectRoot . '/error.log');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->originalErrorLog);
        array_map(unlink(...), glob($this->projectRoot . '/*') ?: []);
        rmdir($this->projectRoot);
    }

    public function testRecognizesLostConnectionsOnly(): void
    {
        $lost = ReconnectTestDeadDatabase::createException(2013);

        $this->assertTrue(DatabaseConnectionLoss::isCause($lost));
        $this->assertTrue(DatabaseConnectionLoss::isCause(new RuntimeException('Wrapped', 0, $lost)));
        $this->assertFalse(DatabaseConnectionLoss::isCause(ReconnectTestDeadDatabase::createException(1213)));
        $this->assertFalse(DatabaseConnectionLoss::isCause(new RuntimeException('server has gone away')));
    }

    public function testJobsStopRetryingOnADeadConnection(): void
    {
        $database = new ReconnectTestDeadDatabase();
        $sleeper = static function (int $seconds): void {
            throw new LogicException('Retried on a dead connection.');
        };
        $jobs = [
            new HourlyCronJob($database, sleeper: $sleeper),
            new DailyCronJob($database, sleeper: $sleeper),
            new WeeklyCronJob($database, sleeper: $sleeper),
            new PlayerRankingCronJob(new PlayerRankingUpdater($database, sleeper: $sleeper)),
        ];

        foreach ($jobs as $job) {
            try {
                $job->run();
                $this->fail($job::class . ' should let a lost connection through.');
            } catch (PDOException $exception) {
                $this->assertTrue(DatabaseConnectionLoss::isCause($exception));
            }
        }
    }

    public function testReconnectsUntilItWorksAndRerunsTheJob(): void
    {
        $freshDatabase = new PDO('sqlite::memory:');
        $connectionAttempts = 0;
        $sleptSeconds = [];
        $usedDatabases = [];

        $bootstrapper = CronJobBootstrapper::create(
            $this->projectRoot,
            connector: static function () use (&$connectionAttempts, $freshDatabase): PDO {
                $connectionAttempts++;

                return $connectionAttempts < 3 ? throw new RuntimeException('Still down') : $freshDatabase;
            },
            sleeper: static function (int $seconds) use (&$sleptSeconds): void {
                $sleptSeconds[] = $seconds;
            },
        );
        $bootstrapper->bootstrap();
        $bootstrapper->runWithReconnect(
            static function (PDO $database) use (&$usedDatabases): CronJobInterface {
                $usedDatabases[] = $database;

                return new ReconnectTestJob($database);
            }
        );

        $this->assertSame([3, 6, 12], $sleptSeconds);
        $this->assertCount(2, $usedDatabases);
        $this->assertSame($freshDatabase, $usedDatabases[1]);
    }

    public function testOtherErrorsAreNotRetried(): void
    {
        $bootstrapper = CronJobBootstrapper::create(
            $this->projectRoot,
            connector: static fn (): PDO => throw new LogicException('Must not reconnect.'),
        );
        $bootstrapper->bootstrap();

        try {
            $bootstrapper->runWithReconnect(
                static fn (PDO $database): CronJobInterface => throw new RuntimeException('Broken job')
            );
            $this->fail('Expected the error to reach the caller.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Broken job', $exception->getMessage());
        }
    }
}

final class ReconnectTestDeadDatabase extends PDO
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:');
    }

    public static function createException(int $errorCode): PDOException
    {
        $exception = new PDOException('SQLSTATE[HY000]: General error: ' . $errorCode);
        $exception->errorInfo = ['HY000', $errorCode, 'Simulated'];

        return $exception;
    }

    public function exec(string $statement): int|false
    {
        throw self::createException(2006);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw self::createException(2006);
    }
}

final readonly class ReconnectTestJob implements CronJobInterface
{
    public function __construct(private PDO $database)
    {
    }

    public function run(): void
    {
        $this->database->exec('SELECT 1');
    }
}
