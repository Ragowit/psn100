<?php

declare(strict_types=1);

namespace PSN100;

use GuzzleHttp\Exception\TransferException;
use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnInvalidResponseException;
use Throwable;
use Tustin\Haste\Exception\UnauthorizedHttpException;

/**
 * Resolves HTTP status codes and retry policy from PlayStation API exceptions.
 *
 * Shared by PSN lookup services and player scan profile synchronization.
 */
final readonly class PsnHttpExceptionClassifier
{
    public static function determineStatusCode(Throwable $exception): ?int
    {
        $response = self::findResponse($exception);

        if ($response !== null) {
            $statusCode = self::extractStatusCodeFromResponse($response);

            if ($statusCode !== null) {
                return $statusCode;
            }
        }

        return self::extractStatusCodeFromThrowable($exception);
    }

    public static function shouldRetryWithDifferentServiceName(Throwable $exception): bool
    {
        $statusCode = self::determineStatusCode($exception);

        if ($statusCode === 400 || $statusCode === 403 || $statusCode === 404) {
            return true;
        }

        if ($statusCode !== null) {
            return false;
        }

        return self::isRetryableKnownHttpException($exception);
    }

    public static function isRetryableKnownHttpException(Throwable $exception): bool
    {
        $retryableExceptionClasses = [
            'Tustin\\Haste\\Exception\\ApiException',
            'Tustin\\Haste\\Exception\\AccessDeniedHttpException',
            'Tustin\\Haste\\Exception\\NotFoundHttpException',
        ];

        if (
            array_any(
                $retryableExceptionClasses,
                static fn (string $retryableExceptionClass): bool => $exception instanceof $retryableExceptionClass
            )
        ) {
            return true;
        }

        $previous = $exception->getPrevious();

        if ($previous instanceof Throwable) {
            return self::isRetryableKnownHttpException($previous);
        }

        return false;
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

            if (
                $current instanceof UnauthorizedHttpException
                || $current instanceof PsnConnectionException
                || $current instanceof PsnInvalidResponseException
            ) {
                return true;
            }

            if ($current instanceof TransferException && self::findResponse($current) === null) {
                return true;
            }
        }

        $statusCode = self::determineStatusCode($exception);

        return $statusCode !== null
            && (in_array($statusCode, [401, 408, 429], true) || ($statusCode >= 500 && $statusCode <= 599));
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

    public static function findResponse(Throwable $exception): ?object
    {
        if (method_exists($exception, 'getResponse')) {
            $response = $exception->getResponse();

            if (is_object($response)) {
                return $response;
            }
        }

        $previous = $exception->getPrevious();

        if ($previous instanceof Throwable) {
            return self::findResponse($previous);
        }

        return null;
    }

    public static function extractStatusCodeFromResponse(object $response): ?int
    {
        if (method_exists($response, 'getStatusCode')) {
            $statusCode = $response->getStatusCode();

            if (is_int($statusCode)) {
                return $statusCode;
            }
        }

        if (method_exists($response, 'getStatus')) {
            $status = $response->getStatus();

            if (is_int($status)) {
                return $status;
            }
        }

        return null;
    }

    public static function extractStatusCodeFromThrowable(Throwable $exception): ?int
    {
        $code = $exception->getCode();

        if (is_int($code) && $code > 0) {
            return $code;
        }

        $previous = $exception->getPrevious();

        if ($previous instanceof Throwable) {
            return self::extractStatusCodeFromThrowable($previous);
        }

        return null;
    }
}
