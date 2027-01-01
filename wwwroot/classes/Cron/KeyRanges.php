<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;

/**
 * Divides all games or players into ranges, for a job that saves a few of them at a time.
 */
final readonly class KeyRanges
{
    private const int GAMES_PER_RANGE = 100;

    private const int PLAYERS_PER_RANGE = 500;

    /**
     * @return list<array{string, string}> the first and the last np communication id in each range
     */
    public static function ofGames(PDO $database): array
    {
        /** @var list<array{string, string}> */
        return self::fetch($database, 'trophy_title_meta', 'np_communication_id', self::GAMES_PER_RANGE);
    }

    /**
     * @return list<array{int, int}> the first and the last account id in each range
     */
    public static function ofPlayers(PDO $database): array
    {
        /** @var list<array{int, int}> */
        return self::fetch($database, 'player', 'account_id', self::PLAYERS_PER_RANGE);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function fetch(PDO $database, string $table, string $key, int $rowsPerRange): array
    {
        $query = $database->prepare(
            <<<SQL
            SELECT MIN({$key}), MAX({$key})
            FROM (SELECT {$key}, ROW_NUMBER() OVER (ORDER BY {$key}) AS place FROM {$table}) numbered
            GROUP BY (place - 1) DIV {$rowsPerRange}
            ORDER BY 1
            SQL
        );
        $query->execute();

        return $query->fetchAll(PDO::FETCH_NUM);
    }
}
