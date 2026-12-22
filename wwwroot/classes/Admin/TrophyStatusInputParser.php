<?php

declare(strict_types=1);

namespace PSN100\Admin;

use InvalidArgumentException;
use PDO;

/**
 * Resolves admin trophy-status form input into trophy IDs.
 */
final readonly class TrophyStatusInputParser
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @return int[]
     */
    #[\NoDiscard]
    public function parseTrophyIds(string $input): array
    {
        $values = preg_split('/[\s,]+/', trim($input));
        if ($values === false) {
            throw new InvalidArgumentException('Unable to read the trophy IDs.');
        }

        $ids = [];

        foreach ($values as $value) {
            if ($value === '') {
                continue;
            }

            if (!ctype_digit($value)) {
                throw new InvalidArgumentException('Invalid trophy ID: ' . $value);
            }

            $ids[] = (int) $value;
        }

        $ids = $ids
            |> array_unique(...)
            |> array_values(...);

        if ($ids === []) {
            throw new InvalidArgumentException('No trophies were provided.');
        }

        return $ids;
    }

    /**
     * @return int[]
     */
    public function getTrophyIdsForGame(int $gameId): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT t.id
            FROM trophy t
            INNER JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            WHERE tt.id = :id
            SQL
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();

        $trophies = $query->fetchAll(PDO::FETCH_COLUMN);

        if ($trophies === []) {
            throw new InvalidArgumentException('No trophies found for the selected game.');
        }

        return $trophies
            |> (fn(array $ids): array => array_map(intval(...), $ids))
            |> array_unique(...)
            |> array_values(...);
    }
}
