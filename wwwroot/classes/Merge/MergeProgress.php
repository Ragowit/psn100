<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * Tells somebody who waits how far the work has come. A merge can take minutes.
 */
final readonly class MergeProgress
{
    /**
     * @param (\Closure(int, string): void)|null $listener receives the progress in percent, and a message
     */
    public function __construct(private ?\Closure $listener = null)
    {
    }

    public function report(int $percent, string $message): void
    {
        if ($this->listener !== null) {
            ($this->listener)($percent, $message);
        }
    }

    /**
     * For a part of the work with many steps.
     *
     * @return \Closure(int, int): void takes the number of steps done and in total
     */
    #[\NoDiscard]
    public function countSteps(int $fromPercent, int $toPercent, string $message): \Closure
    {
        return fn (int $completed, int $total) => $this->report(
            $fromPercent + intdiv(($toPercent - $fromPercent) * $completed, max(1, $total)),
            sprintf('%s (%d/%d)', $message, $completed, $total)
        );
    }
}
