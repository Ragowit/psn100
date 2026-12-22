<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;
use PDO;

/**
 * Links between trophy lists (np_communication_id) and IGDB games.
 */
final readonly class IgdbLinkRepository
{
    public function __construct(private PDO $database)
    {
    }

    public function find(string $npCommunicationId): ?IgdbLink
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                l.np_communication_id,
                l.igdb_game_id,
                l.source,
                l.linked_at,
                l.missing_at,
                g.name,
                g.url
            FROM
                igdb_link l
                LEFT JOIN igdb_game g ON g.id = l.igdb_game_id
            WHERE
                l.np_communication_id = :np_communication_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return new IgdbLink(
            (string) $row['np_communication_id'],
            (int) $row['igdb_game_id'],
            IgdbLinkSource::from((int) $row['source']),
            new DateTimeImmutable((string) $row['linked_at']),
            $row['missing_at'] !== null,
            isset($row['name']) ? (string) $row['name'] : null,
            isset($row['url']) ? (string) $row['url'] : null,
        );
    }

    public function save(string $npCommunicationId, int $igdbGameId, IgdbLinkSource $source): void
    {
        if ($igdbGameId <= 0) {
            throw new \InvalidArgumentException('IGDB ID must be a positive integer.');
        }

        $ownTransaction = !$this->database->inTransaction();
        if ($ownTransaction) {
            $this->database->beginTransaction();
        }

        try {
            $this->remove($npCommunicationId);

            $query = $this->database->prepare(
                <<<'SQL'
                INSERT INTO igdb_link (np_communication_id, igdb_game_id, source)
                VALUES (:np_communication_id, :igdb_game_id, :source)
                SQL
            );
            $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
            $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
            $query->bindValue(':source', $source->value, PDO::PARAM_INT);
            $query->execute();

            if ($ownTransaction) {
                $this->database->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownTransaction) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Links the list unless someone claimed it meanwhile: it already has a
     * link (e.g. set by an admin) or a visitor submission waiting for review.
     * Returns false when the list was claimed.
     */
    public function insertIfUnclaimed(string $npCommunicationId, int $igdbGameId, IgdbLinkSource $source): bool
    {
        if ($igdbGameId <= 0) {
            throw new \InvalidArgumentException('IGDB ID must be a positive integer.');
        }

        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO igdb_link (np_communication_id, igdb_game_id, source)
            SELECT tt.np_communication_id, :igdb_game_id, :source
            FROM trophy_title tt
            WHERE
                tt.np_communication_id = :np_communication_id
                AND NOT EXISTS (
                    SELECT 1 FROM igdb_submission s WHERE s.np_communication_id = :submission_np
                )
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':submission_np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->bindValue(':source', $source->value, PDO::PARAM_INT);

        try {
            $query->execute();
        } catch (\PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return false;
            }

            throw $exception;
        }

        return $query->rowCount() === 1;
    }

    public function remove(string $npCommunicationId): void
    {
        $query = $this->database->prepare('DELETE FROM igdb_link WHERE np_communication_id = :np_communication_id');
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * IGDB games that are linked but not fetched yet.
     *
     * @return list<int>
     */
    public function findUnfetchedGameIds(): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT DISTINCT
                l.igdb_game_id
            FROM
                igdb_link l
                LEFT JOIN igdb_game g ON g.id = l.igdb_game_id
            WHERE
                g.id IS NULL
                AND l.missing_at IS NULL
            ORDER BY
                l.igdb_game_id
            SQL
        );
        $query->execute();

        /** @var list<int|string> $gameIds */
        $gameIds = $query->fetchAll(PDO::FETCH_COLUMN);

        return array_map(intval(...), $gameIds);
    }

    /**
     * @return list<int>
     */
    public function findLinkedGameIds(): array
    {
        $query = $this->database->prepare(
            'SELECT DISTINCT igdb_game_id FROM igdb_link ORDER BY igdb_game_id'
        );
        $query->execute();

        /** @var list<int|string> $gameIds */
        $gameIds = $query->fetchAll(PDO::FETCH_COLUMN);

        return array_map(intval(...), $gameIds);
    }

    /**
     * Flags links to IGDB ids that IGDB did not return, so the frequent sync
     * stops asking for them. The weekly full sync still retries them.
     *
     * @param list<int> $igdbGameIds
     * @return list<int> ids that were not flagged before
     */
    public function markMissing(array $igdbGameIds, DateTimeImmutable $now): array
    {
        $newlyMissing = [];
        $query = $this->database->prepare(
            <<<'SQL'
            UPDATE igdb_link
            SET missing_at = :missing_at
            WHERE igdb_game_id = :igdb_game_id AND missing_at IS NULL
            SQL
        );

        foreach ($igdbGameIds as $igdbGameId) {
            $query->bindValue(':missing_at', $now->format('Y-m-d H:i:s'), PDO::PARAM_STR);
            $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
            $query->execute();

            if ($query->rowCount() > 0) {
                $newlyMissing[] = $igdbGameId;
            }
        }

        return $newlyMissing;
    }

    /**
     * @param list<int> $igdbGameIds
     */
    public function clearMissing(array $igdbGameIds): void
    {
        $query = $this->database->prepare(
            'UPDATE igdb_link SET missing_at = NULL WHERE igdb_game_id = :igdb_game_id AND missing_at IS NOT NULL'
        );

        foreach ($igdbGameIds as $igdbGameId) {
            $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
            $query->execute();
        }
    }
}
