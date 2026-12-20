<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;

/**
 * IGDB games an admin has ruled out for a trophy list, so they aren't linked
 * again automatically or accepted from a new suggestion by mistake.
 */
final readonly class IgdbRejectionRepository
{
    public function __construct(private PDO $database)
    {
    }

    public function add(string $npCommunicationId, int $igdbGameId): void
    {
        if ($this->isRejected($npCommunicationId, $igdbGameId)) {
            return;
        }

        $query = $this->database->prepare(
            'INSERT INTO igdb_rejection (np_communication_id, igdb_game_id) VALUES (:np, :igdb_game_id)'
        );
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->execute();
    }

    public function remove(string $npCommunicationId, int $igdbGameId): void
    {
        $query = $this->database->prepare(
            'DELETE FROM igdb_rejection WHERE np_communication_id = :np AND igdb_game_id = :igdb_game_id'
        );
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->execute();
    }

    public function isRejected(string $npCommunicationId, int $igdbGameId): bool
    {
        $query = $this->database->prepare(
            'SELECT 1 FROM igdb_rejection WHERE np_communication_id = :np AND igdb_game_id = :igdb_game_id'
        );
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->execute();

        return $query->fetchColumn() !== false;
    }
}
