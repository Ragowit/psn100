<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Adds entries to the changelog, which Changelog\Changelog reads.
 */
final readonly class ChangelogWriter
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @param int|null $otherGameId the merged game, when a version is merged, cloned or copied into one, or is taken
     *     out of it
     * @param string|null $extra the name of a game that is deleted
     */
    public function add(
        ChangelogEntryType $type,
        int $gameId,
        ?int $otherGameId = null,
        ?string $extra = null,
    ): void {
        $query = $this->database->prepare(
            'INSERT INTO psn100_change (change_type, param_1, param_2, extra)
            VALUES (:change_type, :game_id, :other_game_id, :extra)'
        );
        $query->bindValue(':change_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':game_id', $gameId, PDO::PARAM_INT);
        $query->bindValue(':other_game_id', $otherGameId, $otherGameId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $query->bindValue(':extra', $extra, $extra === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $query->execute();
    }
}
