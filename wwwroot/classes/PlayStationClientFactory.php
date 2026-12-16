<?php

declare(strict_types=1);

namespace PSN100;

use Tustin\PlayStation\Client;

/**
 * Creates PlayStation API clients with network timeouts.
 *
 * Guzzle waits forever by default. A stalled connection to Sony would then hold
 * a scan worker (and its flock) until someone killed the process. With these
 * limits the request throws a Guzzle exception instead, which the callers'
 * retry and error handling already deal with.
 */
final readonly class PlayStationClientFactory
{
    public const int CONNECT_TIMEOUT_SECONDS = 15;

    /**
     * Whole-request limit. Generous, so large trophy lists still finish.
     */
    public const int REQUEST_TIMEOUT_SECONDS = 120;

    #[\NoDiscard]
    public static function create(): Client
    {
        return new Client(self::guzzleOptions());
    }

    /**
     * @return array{connect_timeout: int, timeout: int}
     */
    #[\NoDiscard]
    public static function guzzleOptions(): array
    {
        return [
            'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
            'timeout' => self::REQUEST_TIMEOUT_SECONDS,
        ];
    }
}
