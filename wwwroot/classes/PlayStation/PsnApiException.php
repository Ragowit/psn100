<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use RuntimeException;

/**
 * Sony answered with an error status. The status is also the exception code.
 */
class PsnApiException extends RuntimeException
{
    /** Statuses that are an answer about the requested player or title. */
    private const array CONCLUSIVE_STATUS_CODES = [400, 403, 404, 415];

    final public function __construct(string $message, public readonly PsnHttpResponse $response)
    {
        parent::__construct($message, $response->statusCode);
    }

    #[\NoDiscard]
    public static function fromResponse(string $url, PsnHttpResponse $response): self
    {
        $message = sprintf(
            'PlayStation API answered HTTP %d for %s',
            $response->statusCode,
            (string) parse_url($url, PHP_URL_PATH),
        );
        $response = $response->withoutBody();

        return match ($response->statusCode) {
            401 => new PsnUnauthorizedException($message, $response),
            404 => new PsnNotFoundException($message, $response),
            default => new self($message, $response),
        };
    }

    /**
     * True when the status says nothing about the requested player or title, so the caller
     * should wait and try again: a rejected token, too many requests, or a problem at Sony.
     */
    #[\NoDiscard]
    public function isTransient(): bool
    {
        return !in_array($this->response->statusCode, self::CONCLUSIVE_STATUS_CODES, true);
    }
}
