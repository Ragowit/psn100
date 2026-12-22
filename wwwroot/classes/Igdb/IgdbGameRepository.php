<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;
use Throwable;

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
        $this->database->beginTransaction();

        try {
            $this->deleteGameRows($game->id);

            $insertGame = $this->database->prepare(
                <<<'SQL'
                INSERT INTO igdb_game (id, `name`, url, playstation_store_url, first_release_date, igdb_updated_at)
                VALUES (:id, :name, :url, :playstation_store_url, :first_release_date, :igdb_updated_at)
                SQL
            );
            $insertGame->bindValue(':id', $game->id, PDO::PARAM_INT);
            $insertGame->bindValue(':name', $game->name, PDO::PARAM_STR);
            $insertGame->bindValue(':url', $game->url, PDO::PARAM_STR);
            $insertGame->bindValue(
                ':playstation_store_url',
                $game->playStationStoreUrl,
                $game->playStationStoreUrl === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );
            if ($game->firstReleaseDate === null) {
                $insertGame->bindValue(':first_release_date', null, PDO::PARAM_NULL);
            } else {
                $insertGame->bindValue(':first_release_date', $game->firstReleaseDate->format('Y-m-d'), PDO::PARAM_STR);
            }
            $insertGame->bindValue(':igdb_updated_at', $game->updatedAt->format('Y-m-d H:i:s'), PDO::PARAM_STR);
            $insertGame->execute();

            $deleteEntity = $this->database->prepare('DELETE FROM igdb_entity WHERE type = :type AND id = :id');
            $insertEntity = $this->database->prepare(
                'INSERT INTO igdb_entity (type, id, `name`) VALUES (:type, :id, :name)'
            );
            $insertRelation = $this->database->prepare(
                <<<'SQL'
                INSERT INTO igdb_game_entity (igdb_game_id, relation, entity_type, entity_id, position)
                VALUES (:igdb_game_id, :relation, :entity_type, :entity_id, :position)
                SQL
            );

            foreach ($game->relations as $position => $relation) {
                $entityType = $relation->relation->entityType()->value;

                $deleteEntity->execute([':type' => $entityType, ':id' => $relation->entityId]);
                $insertEntity->execute([
                    ':type' => $entityType,
                    ':id' => $relation->entityId,
                    ':name' => $relation->entityName,
                ]);
                $insertRelation->execute([
                    ':igdb_game_id' => $game->id,
                    ':relation' => $relation->relation->value,
                    ':entity_type' => $entityType,
                    ':entity_id' => $relation->entityId,
                    ':position' => $position,
                ]);
            }

            $insertReleaseDate = $this->database->prepare(
                <<<'SQL'
                INSERT INTO igdb_release_date (igdb_game_id, platform_id, release_date)
                VALUES (:igdb_game_id, :platform_id, :release_date)
                SQL
            );
            foreach ($game->releaseDates as $platformId => $date) {
                $insertReleaseDate->execute([
                    ':igdb_game_id' => $game->id,
                    ':platform_id' => $platformId,
                    ':release_date' => $date->format('Y-m-d'),
                ]);
            }

            $this->database->commit();
        } catch (Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }

    /**
     * Removes stored IGDB games that no trophy list links to any more.
     *
     * @return int number of games removed
     */
    public function deleteUnlinked(): int
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT g.id
            FROM igdb_game g
            WHERE NOT EXISTS (SELECT 1 FROM igdb_link l WHERE l.igdb_game_id = g.id)
            SQL
        );
        $query->execute();
        $ids = array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN));

        foreach ($ids as $id) {
            $this->database->beginTransaction();

            try {
                $this->deleteGameRows($id);
                $this->database->commit();
            } catch (Throwable $exception) {
                $this->database->rollBack();
                throw $exception;
            }
        }

        $this->database->exec(
            <<<'SQL'
            DELETE FROM igdb_entity
            WHERE NOT EXISTS (
                SELECT 1 FROM igdb_game_entity ge
                WHERE ge.entity_type = igdb_entity.type AND ge.entity_id = igdb_entity.id
            )
            SQL
        );

        return count($ids);
    }

    private function deleteGameRows(int $igdbGameId): void
    {
        foreach (['igdb_game_entity', 'igdb_release_date'] as $table) {
            $query = $this->database->prepare(sprintf('DELETE FROM %s WHERE igdb_game_id = :id', $table));
            $query->bindValue(':id', $igdbGameId, PDO::PARAM_INT);
            $query->execute();
        }

        $query = $this->database->prepare('DELETE FROM igdb_game WHERE id = :id');
        $query->bindValue(':id', $igdbGameId, PDO::PARAM_INT);
        $query->execute();
    }
}
