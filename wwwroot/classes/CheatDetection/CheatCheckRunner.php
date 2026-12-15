<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use PDOException;
use PSN100\Psn100Logger;
use Throwable;

/**
 * Runs the post-scan cheat check for one player. Transient database errors
 * (deadlock, lock wait timeout) are retried with backoff until the check
 * succeeds, so a scan never completes with its check silently skipped. Any
 * other error is a bug or a schema problem: it is logged and the scan goes on.
 */
final readonly class CheatCheckRunner
{
    /** MySQL error codes that are safe to retry: lock wait timeout and deadlock. */
    private const array TRANSIENT_ERROR_CODES = [1205, 1213];

    private const int MAX_DELAY_SECONDS = 60;

    private \Closure $sleeper;

    /**
     * @param \Closure(int): mixed $check Runs the check for an account id.
     */
    public function __construct(
        private \Closure $check,
        private Psn100Logger $logger,
        ?\Closure $sleeper = null,
    ) {
        $this->sleeper = $sleeper ?? sleep(...);
    }

    #[\NoDiscard]
    public static function forService(CheatFlagService $flagService, Psn100Logger $logger): self
    {
        return new self($flagService->checkPlayer(...), $logger);
    }

    public function run(int $accountId, string $onlineId): void
    {
        $delaySeconds = 1;

        while (true) {
            try {
                ($this->check)($accountId);

                return;
            } catch (Throwable $exception) {
                if (!self::isTransient($exception)) {
                    $this->logger->log(sprintf(
                        'Cheat detection failed for %s (%d): %s',
                        $onlineId,
                        $accountId,
                        $exception->getMessage()
                    ));

                    return;
                }

                $this->logger->log(sprintf(
                    'Cheat detection for %s (%d) hit a transient error, retrying in %d s: %s',
                    $onlineId,
                    $accountId,
                    $delaySeconds,
                    $exception->getMessage()
                ));
                ($this->sleeper)($delaySeconds);
                $delaySeconds = min($delaySeconds * 2, self::MAX_DELAY_SECONDS);
            }
        }
    }

    private static function isTransient(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (
                $current instanceof PDOException
                && in_array((int) ($current->errorInfo[1] ?? 0), self::TRANSIENT_ERROR_CODES, true)
            ) {
                return true;
            }
        }

        return false;
    }
}
