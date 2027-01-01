<?php

declare(strict_types=1);

use PSN100\Cron\CronJobInterface;
use PSN100\Cron\CronJobRunner;

require_once __DIR__ . '/MysqlTestCase.php';

final class CronJobRunnerTest extends MysqlTestCase
{
    /** @var list<PDO> */
    private array $connections = [];

    /** @var list<int> */
    private array $pauses = [];

    /** @var list<Throwable> what happens when the runner connects, before it works */
    private array $connectionErrors = [];

    private string $errorLog = '';

    private string|false $previousErrorLog = false;

    private string $memoryLimit = '';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->connections = [];
        $this->pauses = [];
        $this->connectionErrors = [];
        $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'psn100-');
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);
        $this->memoryLimit = (string) ini_get('memory_limit');
    }

    #[\Override]
    protected function tearDown(): void
    {
        ini_set('memory_limit', $this->memoryLimit);
        ini_set('error_log', (string) $this->previousErrorLog);
        unlink($this->errorLog);
    }

    public function testAJobStartsOverOnANewConnectionWhenItLosesTheFirst(): void
    {
        $usedConnections = [];
        $work = function (PDO $database) use (&$usedConnections): void {
            $usedConnections[] = $database;

            if (count($usedConnections) === 1) {
                $this->database->exec('KILL ' . $database->query('SELECT CONNECTION_ID()')->fetchColumn());
            }

            @$database->exec("INSERT INTO log (message) VALUES ('Done')");
        };

        $this->createRunner()->run(
            static fn (PDO $database): CronJobInterface => new CronJobRunnerTestJob(
                static fn (): null => $work($database)
            )
        );

        $this->assertCount(2, $this->connections);
        $this->assertSame($this->connections, $usedConnections);
        $this->assertSame([3], $this->pauses);
        $this->assertSame(1, $this->database->query('SELECT COUNT(*) FROM log')->fetchColumn());
        $this->assertStringContainsString('server has gone away', $this->readErrorLog());
    }

    public function testAJobWaitsUntilTheDatabaseCanBeReached(): void
    {
        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->connectionErrors[] = new RuntimeException('Can not connect', 0, new PDOException('No such file'));
        }

        $runs = 0;
        $this->createRunner()->run(static function () use (&$runs): CronJobInterface {
            return new CronJobRunnerTestJob(static function () use (&$runs): void {
                $runs++;
            });
        });

        $this->assertSame([1, [3, 6, 12, 24, 48, 60]], [$runs, $this->pauses]);
        $this->assertStringContainsString('tries again in 60 seconds: No such file', $this->readErrorLog());
    }

    public function testOtherErrorsEndTheJob(): void
    {
        $error = new RuntimeException('Something is wrong in the code.');

        try {
            $this->createRunner()->run(
                static fn (): CronJobInterface => new CronJobRunnerTestJob(static fn (): never => throw $error)
            );
        } catch (RuntimeException $exception) {
            $this->assertSame([$error, []], [$exception, $this->pauses]);

            return;
        }

        $this->fail('Expected the error to reach the caller.');
    }

    public function testAScriptThatIsStillRunningIsLeftAlone(): void
    {
        $runs = 0;
        $start = function () use (&$runs): void {
            $this->createRunner()->runAlone(
                $this->errorLog,
                static function () use (&$runs): CronJobInterface {
                    return new CronJobRunnerTestJob(static function () use (&$runs): void {
                        $runs++;
                    });
                }
            );
        };

        $this->createRunner()->runAlone(
            $this->errorLog,
            static fn (): CronJobInterface => new CronJobRunnerTestJob($start)
        );
        $this->assertSame(0, $runs);
        $this->assertStringContainsString(
            basename($this->errorLog) . ' is still running since the last time.',
            $this->readErrorLog()
        );

        $start();
        $this->assertSame(1, $runs);
    }

    public function testAJobGetsMoreMemoryThanAPage(): void
    {
        foreach (['128M' => '512M', '1G' => '1G', '-1' => '-1'] as $limit => $expected) {
            ini_set('memory_limit', (string) $limit);
            $this->createRunner()->run(
                static fn (): CronJobInterface => new CronJobRunnerTestJob(static fn (): null => null)
            );

            $this->assertSame($expected, ini_get('memory_limit'));
        }
    }

    private function createRunner(): CronJobRunner
    {
        return new CronJobRunner(
            function (): PDO {
                $error = array_shift($this->connectionErrors);

                return $error === null
                    ? $this->connections[] = MysqlTestDatabase::openSecondConnection()
                    : throw $error;
            },
            function (int $seconds): void {
                $this->pauses[] = $seconds;

                if (count($this->pauses) > 10) {
                    throw new LogicException('The job does not get any further: ' . $this->readErrorLog());
                }
            }
        );
    }

    private function readErrorLog(): string
    {
        return (string) file_get_contents($this->errorLog);
    }
}

final readonly class CronJobRunnerTestJob implements CronJobInterface
{
    /**
     * @param Closure(): mixed $work
     */
    public function __construct(private Closure $work)
    {
    }

    #[\Override]
    public function run(): void
    {
        ($this->work)();
    }
}
