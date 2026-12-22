<?php

declare(strict_types=1);

namespace PSN100;

use PDOException;
use Throwable;

/**
 * Recognizes errors that mean the MySQL connection itself is gone.
 *
 * PDO never reconnects, so every later statement on the same handle fails too. Code that
 * retries forever must not retry these on the old handle; it has to get a new connection.
 */
final readonly class DatabaseConnectionLoss
{
    /**
     * 1053 server shutdown in progress, 2006 server has gone away, 2013 lost connection
     * during query, 4031 disconnected because of inactivity.
     */
    private const array ERROR_CODES = [1053, 2006, 2013, 4031];

    public static function isCause(Throwable $exception): bool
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
