<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use RuntimeException;

/**
 * No complete response was received: DNS, connection, TLS or timeout.
 */
final class PsnConnectionException extends RuntimeException implements PsnException
{
    public function __construct(string $message, public readonly bool $timedOut = false)
    {
        parent::__construct($message);
    }

    #[\NoDiscard]
    #[\Override]
    public function isTransient(): bool
    {
        return true;
    }

    #[\NoDiscard]
    #[\Override]
    public function isUnusableAnswer(): bool
    {
        return false;
    }
}
