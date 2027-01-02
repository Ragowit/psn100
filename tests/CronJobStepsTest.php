<?php

declare(strict_types=1);

use PSN100\Cron\CodeChangeWatcher;
use PSN100\Cron\CronJobSteps;
use PSN100\Psn100Logger;

require_once __DIR__ . '/MysqlTestCase.php';

final class CronJobStepsTest extends MysqlTestCase
{
    /** @var list<int> */
    private array $pauses = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->pauses = [];
    }

    public function testAStepStartsOverUntilItSucceeds(): void
    {
        $attempts = 0;

        $result = $this->createSteps($this->database)->run('counting', static function () use (&$attempts): string {
            return match (++$attempts) {
                // A class can be missing for a moment while new code is being uploaded.
                1 => throw new Error('Attempt 1'),
                8 => 'Done',
                default => throw new RuntimeException("Attempt {$attempts}"),
            };
        });

        $this->assertSame('Done', $result);
        $this->assertSame([3, 6, 12, 24, 48, 60, 60], $this->pauses);

        $log = $this->fetchLog();
        $this->assertCount(7, $log);
        $this->assertStringContainsString(
            'Test job (counting) failed, retrying in 3 s: Attempt 1 (CronJobStepsTest.php:',
            $log[0]
        );
        $this->assertStringContainsString('failed, retrying in 60 s: Attempt 7', $log[6]);
    }

    public function testTheNextStepBeginsWithAShortPauseAgain(): void
    {
        $steps = $this->createSteps($this->database);

        foreach ([1, 2] as $step) {
            $attempts = 0;
            $steps->run("step {$step}", static function () use (&$attempts): void {
                if (++$attempts < 3) {
                    throw new RuntimeException('Failed');
                }
            });
        }

        $this->assertSame([3, 6, 3, 6], $this->pauses);
    }

    public function testOnlyTheRangeThatFailedStartsOver(): void
    {
        $ranges = [];

        $this->createSteps($this->database)->runInRanges(
            'saving',
            static fn (): array => [[1, 2], [3, 4], [5, 5]],
            static function (int $first, int $last) use (&$ranges): void {
                $ranges[] = [$first, $last];

                if ($ranges === [[1, 2], [3, 4]]) {
                    throw new RuntimeException('Somebody else is changing 4.');
                }
            }
        );

        $this->assertSame([[1, 2], [3, 4], [3, 4], [5, 5]], $ranges);
        $this->assertSame([3], $this->pauses);
    }

    public function testAStepStartsOverWhenItsRangesCanNotBeListed(): void
    {
        $attempts = 0;
        $ranges = [];

        $this->createSteps($this->database)->runInRanges(
            'saving',
            static function () use (&$attempts): array {
                return ++$attempts === 1 ? throw new RuntimeException('Too many connections') : [[1, 2]];
            },
            static function (int $first, int $last) use (&$ranges): void {
                $ranges[] = [$first, $last];
            }
        );

        $this->assertSame([[1, 2]], $ranges);
        $this->assertSame([3], $this->pauses);
    }

    public function testAStepStartsOverAlsoWhenTheFailureCanNotBeLogged(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection();
        $connection->exec('SET SESSION TRANSACTION READ ONLY');
        $errorLog = (string) tempnam(sys_get_temp_dir(), 'psn100-');
        $previous = ini_set('error_log', $errorLog);
        $attempts = 0;

        try {
            $this->createSteps($connection)->run('counting', static function () use (&$attempts): void {
                if (++$attempts === 1) {
                    throw new RuntimeException('The disk is full.');
                }
            });
        } finally {
            ini_set('error_log', (string) $previous);
            $logged = (string) file_get_contents($errorLog);
            unlink($errorLog);
        }

        $this->assertSame([2, [3], []], [$attempts, $this->pauses, $this->fetchLog()]);
        $this->assertStringContainsString('Test job (counting) failed, retrying in 3 s: The disk is full.', $logged);
    }

    public function testAStepThatCanWaitIsOnlyTriedOnce(): void
    {
        $attempts = 0;
        $steps = $this->createSteps($this->database);

        $steps->tryOnce('asking', static function () use (&$attempts): never {
            $attempts++;

            throw new Error('Nobody answered.');
        });
        $steps->tryOnce('asking somebody else', static function () use (&$attempts): void {
            $attempts++;
        });

        $this->assertSame([2, []], [$attempts, $this->pauses]);
        $log = $this->fetchLog();
        $this->assertCount(1, $log);
        $this->assertStringContainsString(
            'Test job (asking) failed, trying again the next time: Nobody answered. (CronJobStepsTest.php:',
            $log[0]
        );
    }

    public function testALostConnectionIsLeftToTheCaller(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection();
        $this->database->exec('KILL ' . $connection->query('SELECT CONNECTION_ID()')->fetchColumn());

        try {
            $this->createSteps($connection)->run('counting', static fn (): int|false => @$connection->exec('DO 1'));
        } catch (PDOException $exception) {
            $this->assertSame([2006, []], [$exception->errorInfo[1], $this->pauses]);

            return;
        }

        $this->fail('Expected the lost connection to be reported.');
    }

    public function testAStepThatFailsIsLeftToTheNewCodeWhenThereIsSome(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'psn100-');
        $watcher = new CodeChangeWatcher([$file], 0, 0);
        $steps = new CronJobSteps('Test job', new Psn100Logger($this->database), function (int $seconds) use ($file): void {
            $this->pause($seconds);

            if (count($this->pauses) === 3) {
                file_put_contents($file, '<?php // Corrected');
            }
        }, codeChangeWatcher: $watcher);

        try {
            $steps->run('counting', static fn (): never => throw new Error('No such method'));
        } catch (Error $exception) {
            $this->assertSame(['No such method', [3, 6, 12]], [$exception->getMessage(), $this->pauses]);

            return;
        } finally {
            unlink($file);
        }

        $this->fail('Expected the failure to reach the caller.');
    }

    private function createSteps(PDO $database): CronJobSteps
    {
        return new CronJobSteps('Test job', new Psn100Logger($database), $this->pause(...));
    }

    private function pause(int $seconds): void
    {
        $this->pauses[] = $seconds;

        if (count($this->pauses) > 10) {
            throw new LogicException('The step starts over for ever.');
        }
    }

    /**
     * @return list<string>
     */
    private function fetchLog(): array
    {
        return $this->database->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }
}
