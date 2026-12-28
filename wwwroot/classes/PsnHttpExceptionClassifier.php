<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnInvalidResponseException;
use Throwable;

/**
 * Resolves HTTP status codes and retry policy from PlayStation API exceptions.
 *
 * Shared by PSN lookup services and player scan profile synchronization.
 */
final readonly class PsnHttpExceptionClassifier
{
    /**
     * PsnApiException has the HTTP status as its code, and may be wrapped in another exception.
     */
    public static function determineStatusCode(Throwable $exception): ?int
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $code = $current->getCode();

            if (is_int($code) && $code > 0) {
                return $code;
            }
        }

        return null;
    }

    public static function shouldRetryWithDifferentServiceName(Throwable $exception): bool
    {
        return in_array(self::determineStatusCode($exception), [400, 403, 404], true);
    }

    /**
     * True for failures that say nothing about the requested player: the request never got an
     * answer (timeout, DNS, dropped connection), our own token was rejected, or Sony was
     * overloaded or broken. Callers should wait and try again instead of acting on them.
     */
    public static function isTransient(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof PsnApiException) {
                return $current->isTransient();
            }

            if ($current instanceof PsnConnectionException || $current instanceof PsnInvalidResponseException) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when Sony answered, but with a server error or something unreadable. isTransient() is true
     * as well, but the cause can be this very player, so a caller must not keep trying the same one.
     */
    public static function isUnusableAnswer(Throwable $exception): bool
    {
        return $exception instanceof PsnInvalidResponseException
            || ($exception instanceof PsnApiException && $exception->response->statusCode >= 500);
    }
}
