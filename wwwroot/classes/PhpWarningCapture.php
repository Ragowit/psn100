<?php

declare(strict_types=1);

namespace PSN100;

use ErrorException;

/**
 * Runs a built-in function that reports failure as a PHP warning (file and stream
 * functions) and turns that warning into an exception.
 *
 * Use it instead of the @ operator, which hides the reason ("Permission denied",
 * "Connection timed out") that callers need in their own error message.
 */
final readonly class PhpWarningCapture
{
    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     * @throws ErrorException When the operation raises a warning, notice or deprecation.
     */
    public static function run(callable $operation): mixed
    {
        set_error_handler(
            static function (int $severity, string $message, string $file, int $line): never {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
        );

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
