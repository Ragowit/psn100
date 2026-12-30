<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOException;
use Throwable;

/**
 * Saves everything that a piece of work does in the database, or nothing of it.
 */
final readonly class DatabaseTransaction
{
    private const int RETRY_DELAY_SECONDS = 5;

    /**
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    public static function run(PDO $database, \Closure $work): mixed
    {
        $database->beginTransaction();

        try {
            $result = $work();
            $database->commit();
        } catch (Throwable $exception) {
            // MySQL has already ended the transaction after a deadlock or a lost connection.
            if ($database->inTransaction()) {
                $database->rollBack();
            }

            throw $exception;
        }

        return $result;
    }

    /**
     * Starts the work over as long as other transactions are in the way of it.
     *
     * @template T
     * @param \Closure(): T $work
     * @param \Closure(int): mixed $sleeper
     * @return T
     */
    public static function runUntilDone(PDO $database, \Closure $work, \Closure $sleeper): mixed
    {
        while (true) {
            try {
                return self::run($database, $work);
            } catch (PDOException $exception) {
                if (!DatabaseLockConflict::matches($exception)) {
                    throw $exception;
                }

                $sleeper(self::RETRY_DELAY_SECONDS);
            }
        }
    }
}
