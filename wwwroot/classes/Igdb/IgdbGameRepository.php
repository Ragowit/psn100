<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;
use PSN100\DatabaseTransaction;

/**
 * Stores fetched IGDB games in igdb_game, igdb_entity, igdb_game_entity and
 * igdb_release_date.
 */
final readonly class IgdbGameRepository
{
    public function __construct(private PDO $database)
    {
    }

    public function save(IgdbGame $game): void
    {
        DatabaseTransaction::run($this->database, function () use ($game): void {
            $this->saveGame($game);
            $this->saveRelations($game);
            $this->saveReleaseDates($game);
        });
    }

    /**
     * Removes stored IGDB games that no trophy list links to any more.
     */
    public function deleteUnlinked(): void
    {
        $this->database->prepare(
            <<<'SQL'
            DELETE FROM igdb_game
            WHERE NOT EXISTS (
                SELECT 1 FROM igdb_link l
                WHERE l.igdb_game_id = igdb_game.id
            )
            SQL
        )->execute();
        $this->database->prepare(
            <<<'SQL'
            DELETE FROM igdb_entity
            WHERE NOT EXISTS (
                SELECT 1 FROM igdb_game_entity ge
                WHERE ge.entity_type = igdb_entity.type AND ge.entity_id = igdb_entity.id
            )
            SQL
        )->execute();
    }

    private function saveGame(IgdbGame $game): void
    {
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO igdb_game (id, `name`, url, playstation_store_url, first_release_date, igdb_updated_at)
            VALUES (:id, :name, :url, :playstation_store_url, :first_release_date, :igdb_updated_at) AS new
            ON DUPLICATE KEY UPDATE
                `name` = new.`name`,
                url = new.url,
                playstation_store_url = new.playstation_store_url,
                first_release_date = new.first_release_date,
                igdb_updated_at = new.igdb_updated_at,
                fetched_at = CURRENT_TIMESTAMP
            SQL
        );
        $query->execute([
            ':id' => $game->id,
            ':name' => $game->name,
            ':url' => $game->url,
            ':playstation_store_url' => $game->playStationStoreUrl,
            ':first_release_date' => $game->firstReleaseDate?->format('Y-m-d'),
            ':igdb_updated_at' => $game->updatedAt->format('Y-m-d H:i:s'),
        ]);
    }

    private function saveRelations(IgdbGame $game): void
    {
        $this->database->prepare('DELETE FROM igdb_game_entity WHERE igdb_game_id = ?')->execute([$game->id]);
        $saveEntity = $this->database->prepare(
            <<<'SQL'
            INSERT INTO igdb_entity (type, id, `name`)
            VALUES (:type, :id, :name) AS new
            ON DUPLICATE KEY UPDATE `name` = new.`name`
            SQL
        );
        $saveRelation = $this->database->prepare(
            <<<'SQL'
            INSERT INTO igdb_game_entity (igdb_game_id, relation, entity_type, entity_id, position)
            VALUES (:igdb_game_id, :relation, :entity_type, :entity_id, :position)
            SQL
        );

        foreach ($game->relations as $position => $relation) {
            $entityType = $relation->relation->entityType()->value;
            $saveEntity->execute([
                ':type' => $entityType,
                ':id' => $relation->entityId,
                ':name' => $relation->entityName,
            ]);
            $saveRelation->execute([
                ':igdb_game_id' => $game->id,
                ':relation' => $relation->relation->value,
                ':entity_type' => $entityType,
                ':entity_id' => $relation->entityId,
                ':position' => $position,
            ]);
        }
    }

    private function saveReleaseDates(IgdbGame $game): void
    {
        $this->database->prepare('DELETE FROM igdb_release_date WHERE igdb_game_id = ?')->execute([$game->id]);
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO igdb_release_date (igdb_game_id, platform_id, release_date)
            VALUES (:igdb_game_id, :platform_id, :release_date)
            SQL
        );

        foreach ($game->releaseDates as $platformId => $date) {
            $query->execute([
                ':igdb_game_id' => $game->id,
                ':platform_id' => $platformId,
                ':release_date' => $date->format('Y-m-d'),
            ]);
        }
    }
}
