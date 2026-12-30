<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Adds entries to the changelog, which ChangelogService reads.
 */
final readonly class ChangelogWriter
{
    public function __construct(private PDO $database)
    {
    }

    public function add(ChangelogEntryType $type, int $gameId): void
    {
        $query = $this->database->prepare(
            'INSERT INTO psn100_change (change_type, param_1) VALUES (:change_type, :game_id)'
        );
        $query->bindValue(':change_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':game_id', $gameId, PDO::PARAM_INT);
        $query->execute();
    }
}
