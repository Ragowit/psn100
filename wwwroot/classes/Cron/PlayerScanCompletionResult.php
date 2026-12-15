<?php

declare(strict_types=1);

namespace PSN100\Cron;

/**
 * Outcome of post-scan player aggregation during a worker scan.
 */
final readonly class PlayerScanCompletionResult
{
    private function __construct(final public PlayerScanCompletionStatus $status)
    {
    }

    #[\NoDiscard]
    public static function completed(): self
    {
        return new self(PlayerScanCompletionStatus::Completed);
    }

    #[\NoDiscard]
    public static function continueScan(): self
    {
        return new self(PlayerScanCompletionStatus::ContinueScan);
    }

    public function shouldContinueScan(): bool
    {
        return $this->status === PlayerScanCompletionStatus::ContinueScan;
    }
}
