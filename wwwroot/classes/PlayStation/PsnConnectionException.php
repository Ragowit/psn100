<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use RuntimeException;

/**
 * No complete response was received: DNS, connection, TLS or timeout.
 */
final class PsnConnectionException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $timedOut = false)
    {
        parent::__construct($message);
    }
}
