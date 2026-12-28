<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

final readonly class PsnHttpResponse
{
    /** Headers that say nothing about where an answer came from, or that must not be logged. */
    private const array UNLOGGED_HEADERS = [
        'authorization',
        'content-security-policy',
        'content-type',
        'nel',
        'report-to',
        'set-cookie',
        'strict-transport-security',
    ];

    private const int MAX_LOGGED_VALUE_LENGTH = 100;
    private const int MAX_LOGGED_HEADERS = 25;

    /**
     * @param array<string, string> $headers Keyed by lowercase name.
     */
    public function __construct(
        public int $statusCode,
        public array $headers,
        public string $body,
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    /**
     * Drops the body, so the headers can be kept without a large trophy list.
     */
    #[\NoDiscard]
    public function withoutBody(): self
    {
        return clone($this, ['body' => '']);
    }

    /**
     * The headers in one line for the log, e.g. to see whether a faulty answer came from a cache.
     */
    #[\NoDiscard]
    public function describeHeaders(): string
    {
        $described = [];

        foreach ($this->headers as $name => $value) {
            if (!in_array($name, self::UNLOGGED_HEADERS, true)) {
                $value = mb_scrub($value, 'UTF-8');
                $described[] = $name . '=' . mb_strimwidth($value, 0, self::MAX_LOGGED_VALUE_LENGTH, '…', 'UTF-8');
            }
        }

        return implode('; ', array_slice($described, 0, self::MAX_LOGGED_HEADERS));
    }
}
