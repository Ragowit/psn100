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

                $this->log(sprintf(
                    '%s (%s) failed, retrying in %d s: %s (%s:%d)',
                    $this->job,
                    $step,
                    $pause,
                    $exception->getMessage(),
                    basename($exception->getFile()),
                    $exception->getLine()
                ));
                ($this->sleeper)($pause);
                $pause = min($pause * 2, $this->longestPauseSeconds);
            }
        }
    }

    private function log(string $message): void
    {
        try {
            $this->logger->log($message);
        } catch (Throwable) {
            // What is wrong with the database must not keep the step from starting over.
            error_log($message);
        }
    }
}
