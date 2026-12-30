<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnInvalidResponseException;
use Throwable;

/**
 * Tells what a failed request to the PlayStation API says about the requested player.
 */
final readonly class PsnHttpExceptionClassifier
{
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
