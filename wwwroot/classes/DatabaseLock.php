<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use RuntimeException;

/**
 * Lets one connection at a time do a piece of work, which can have many transactions.
 */
final readonly class DatabaseLock
{
    /**
     * Waits for as long as it takes. MySQL gives up the lock of a connection that is lost.
     *
     * @template T
     * @param string $name at most 64 characters
     * @param \Closure(): T $work
     * @return T
     */
    public static function run(PDO $database, string $name, \Closure $work): mixed
    {
        $query = $database->prepare('SELECT GET_LOCK(:name, -1)');
        $query->bindValue(':name', $name, PDO::PARAM_STR);
        $query->execute();

        if ((int) $query->fetchColumn() !== 1) {
            throw new RuntimeException(sprintf('MySQL did not give out the lock "%s".', $name));
        }

        try {
            return $work();
        } finally {
            $query = $database->prepare('SELECT RELEASE_LOCK(:name)');
            $query->bindValue(':name', $name, PDO::PARAM_STR);
            $query->execute();
            $query->closeCursor();
        }
    }
}
