<?php

declare(strict_types=1);

namespace PSN100\Cron;

use RuntimeException;
use Throwable;

/**
 * The scan of a player can't be finished now, and has to start over.
 *
 * Nothing that was saved so far is lost: the next scan goes on with the titles that are left.
 */
final class RestartScanException extends RuntimeException
{
    /**
     * @param string $reason A sentence for the worker page. It is shown while the worker waits.
     */
    public function __construct(
        string $reason = '',
        public readonly int $waitSeconds = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($reason, 0, $previous);
    }

    #[\NoDiscard]
    public static function afterInvalidAnswer(string $onlineId, ?Throwable $previous = null): self
    {
        return new self(
            sprintf('Encountered an invalid response from the PlayStation API while scanning %s.', $onlineId),
            60,
            $previous
        );
    }
}
