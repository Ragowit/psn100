<?php

declare(strict_types=1);

namespace PSN100;

final readonly class HttpResponseHeaders
{
    /**
     * Whether the final response in a stream-wrapper header list has a 2xx status.
     *
     * PHP's HTTP stream wrapper follows redirects and lists the headers of every
     * response in the chain, so the first status line can be a 301/302 while the
     * last one is the 200 that delivered the body. An empty list (for example a
     * non-HTTP URL) counts as success.
     *
     * @param list<string>|null $headers Result of http_get_last_response_headers().
     */
    #[\NoDiscard]
    public static function isFinalStatusSuccessful(?array $headers): bool
    {
        $statusLine = self::finalStatusLine($headers);

        if ($statusLine === null) {
            return true;
        }

        return preg_match('/^HTTP\/\S+\s+2\d\d\b/', $statusLine) === 1;
    }

    /**
     * The status line of the final response in the chain, e.g. "HTTP/1.1 503 Service Unavailable".
     *
     * @param list<string>|null $headers Result of http_get_last_response_headers().
     */
    #[\NoDiscard]
    public static function finalStatusLine(?array $headers): ?string
    {
        $statusLines = array_filter(
            $headers ?? [],
            static fn (string $header): bool => str_starts_with($header, 'HTTP/'),
        );

        return array_last($statusLines);
    }
}
