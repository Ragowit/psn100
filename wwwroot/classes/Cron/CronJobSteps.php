<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\DatabaseConnectionLoss;
use PSN100\Psn100Logger;
use Throwable;

/**
 * Runs a cron job step by step, and every step until it succeeds.
 *
 * A failure is logged and the step starts over, after a pause that gets longer for each failure in a row. When new code
 * has been uploaded since the job started, only a new process can use it, so the job ends with the next failure. Cron
 * starts it again.
 */
final readonly class CronJobSteps
{
    private CodeChangeWatcher $codeChangeWatcher;

    /**
     * @param string $job what the log calls it
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        private string $job,
        private Psn100Logger $logger,
        private \Closure $sleeper,
        private int $firstPauseSeconds = 3,
        private int $longestPauseSeconds = 60,
        ?CodeChangeWatcher $codeChangeWatcher = null,
    ) {
        $this->codeChangeWatcher = $codeChangeWatcher ?? CodeChangeWatcher::forApplicationCode();
    }

    /**
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    public function run(string $step, \Closure $work): mixed
    {
        $pause = $this->firstPauseSeconds;

        while (true) {
            try {
                return $work();
            } catch (Throwable $exception) {
                // CronJobRunner starts over on a new connection when it was lost.
                if (DatabaseConnectionLoss::isCause($exception) || $this->codeChangeWatcher->hasChanged()) {
                    throw $exception;
                }

                $this->logFailure($step, $exception, "retrying in {$pause} s");
                ($this->sleeper)($pause);
                $pause = min($pause * 2, $this->longestPauseSeconds);
            }
        }
    }

    /**
     * Runs a step for a few rows at a time, so that nobody has to wait long for the rows that it locks.
     *
     * @template T of int|string
     * @param \Closure(): list<array{T, T}> $ranges the first and the last key of the rows each time, from KeyRanges
     * @param \Closure(T, T): mixed $work
     */
    public function runInRanges(string $step, \Closure $ranges, \Closure $work): void
    {
        foreach ($this->run($step, $ranges) as [$first, $last]) {
            $this->run($step, static fn (): mixed => $work($first, $last));
        }
    }

    /**
     * Runs a step that can wait until the job runs the next time, such as a download from another site. It doesn't
     * start over when it fails, because then the job couldn't run again until that site has answered.
     *
     * @param \Closure(): mixed $work
     */
    public function tryOnce(string $step, \Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            $this->logFailure($step, $exception, 'trying again the next time');
        }
    }

    private function logFailure(string $step, Throwable $exception, string $plan): void
    {
        $message = sprintf(
            '%s (%s) failed, %s: %s (%s:%d)',
            $this->job,
            $step,
            $plan,
            $exception->getMessage(),
            basename($exception->getFile()),
            $exception->getLine()
        );

        try {
            $this->logger->log($message);
        } catch (Throwable) {
            // What is wrong with the database must not stop the job.
            error_log($message);
        }
    }
}
