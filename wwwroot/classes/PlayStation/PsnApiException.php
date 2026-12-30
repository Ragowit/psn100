<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use RuntimeException;

/**
 * Sony answered with an error status. The status is also the exception code.
 */
class PsnApiException extends RuntimeException implements PsnException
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

    #[\NoDiscard]
    #[\Override]
    public function isTransient(): bool
    {
        return !in_array($this->response->statusCode, self::CONCLUSIVE_STATUS_CODES, true);
    }

    #[\NoDiscard]
    #[\Override]
    public function isUnusableAnswer(): bool
    {
        return $this->response->statusCode >= 500;
    }
}
