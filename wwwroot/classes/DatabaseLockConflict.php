<?php

declare(strict_types=1);

namespace PSN100;

use PDOException;
use Throwable;

/**
 * Tells when a statement failed only because another transaction was in the way. It succeeds when it is tried
 * again, together with the rest of its transaction.
 */
final readonly class DatabaseLockConflict
{
    /** MySQL's error codes for a lock wait timeout and for a deadlock. */
    private const array ERROR_CODES = [1205, 1213];

    #[\NoDiscard]
    public static function matches(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (
                $current instanceof PDOException
                && in_array((int) ($current->errorInfo[1] ?? 0), self::ERROR_CODES, true)
            ) {
                return true;
            }
        }

        return false;
    }
}
