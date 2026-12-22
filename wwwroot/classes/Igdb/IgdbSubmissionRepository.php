<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;
use PDOException;

/**
 * Visitors' IGDB suggestions and wrong-link reports (igdb_submission).
 */
final readonly class IgdbSubmissionRepository
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @return bool false when this IP already has an open submission for the list
     */
    public function create(
        string $npCommunicationId,
        IgdbSubmissionKind $kind,
        ?IgdbReference $reference,
        ?int $reportedIgdbGameId,
        string $ipAddress
    ): bool {
        if ($this->hasOpenSubmission($npCommunicationId, $ipAddress)) {
            return false;
        }

        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO igdb_submission
                (np_communication_id, kind, igdb_reference, reported_igdb_id, ip_address, lookup_status)
            VALUES
                (:np, :kind, :igdb_reference, :reported_igdb_id, :ip_address, :lookup_status)
            SQL
        );
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':kind', $kind->value, PDO::PARAM_INT);
        $query->bindValue(':igdb_reference', $reference?->toStorage() ?? '', PDO::PARAM_STR);
        if ($reportedIgdbGameId === null) {
            $query->bindValue(':reported_igdb_id', null, PDO::PARAM_NULL);
        } else {
            $query->bindValue(':reported_igdb_id', $reportedIgdbGameId, PDO::PARAM_INT);
        }
        $query->bindValue(':ip_address', $ipAddress, PDO::PARAM_STR);
        $status = $reference === null ? IgdbLookupStatus::NotNeeded : IgdbLookupStatus::Pending;
        $query->bindValue(':lookup_status', $status->value, PDO::PARAM_INT);

        try {
            $query->execute();
        } catch (PDOException $exception) {
            // Two requests from the same IP at once: the unique key keeps one.
            if ($exception->getCode() === '23000') {
                return false;
            }

            throw $exception;
        }

        return true;
    }

    public function hasOpenSubmission(string $npCommunicationId, string $ipAddress): bool
    {
        $query = $this->database->prepare(
            'SELECT 1 FROM igdb_submission WHERE np_communication_id = :np AND ip_address = :ip_address'
        );
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':ip_address', $ipAddress, PDO::PARAM_STR);
        $query->execute();

        return $query->fetchColumn() !== false;
    }

    /**
     * @return array<int, IgdbReference> submission id => reference, oldest first
     */
    public function findPendingLookups(int $limit): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT id, igdb_reference
            FROM igdb_submission
            WHERE lookup_status = :status
            ORDER BY id
            LIMIT :limit
            SQL
        );
        $query->bindValue(':status', IgdbLookupStatus::Pending->value, PDO::PARAM_INT);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();

        $result = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reference = IgdbReference::fromStorage((string) $row['igdb_reference']);
            if ($reference === null) {
                $this->markNotFound((int) $row['id']);
                continue;
            }

            $result[(int) $row['id']] = $reference;
        }

        return $result;
    }

    public function markFound(
        int $submissionId,
        int $igdbGameId,
        string $name,
        string $url,
        string $platforms
    ): void {
        $query = $this->database->prepare(
            <<<'SQL'
            UPDATE igdb_submission
            SET
                lookup_status = :status,
                proposed_igdb_id = :igdb_game_id,
                igdb_name = :name,
                igdb_url = :url,
                igdb_platforms = :platforms
            WHERE id = :id
            SQL
        );
        $query->bindValue(':status', IgdbLookupStatus::Found->value, PDO::PARAM_INT);
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->bindValue(':name', mb_substr($name, 0, 255), PDO::PARAM_STR);
        $query->bindValue(':url', $url, PDO::PARAM_STR);
        $query->bindValue(':platforms', mb_substr($platforms, 0, 255), PDO::PARAM_STR);
        $query->bindValue(':id', $submissionId, PDO::PARAM_INT);
        $query->execute();
    }

    /**
     * Wrong-link reports whose proposed game turned out to be the linked game
     * (named by URL, so it couldn't be caught when sent) become plain
     * "no IGDB game fits" reports.
     */
    public function clearReportsNamingTheLinkedGame(): int
    {
        $query = $this->database->prepare(
            <<<'SQL'
            UPDATE igdb_submission
            SET
                igdb_reference = '',
                proposed_igdb_id = NULL,
                igdb_name = NULL,
                igdb_url = NULL,
                igdb_platforms = NULL,
                lookup_status = :not_needed
            WHERE kind = :wrong_link AND proposed_igdb_id = reported_igdb_id
            SQL
        );
        $query->bindValue(':not_needed', IgdbLookupStatus::NotNeeded->value, PDO::PARAM_INT);
        $query->bindValue(':wrong_link', IgdbSubmissionKind::WrongLink->value, PDO::PARAM_INT);
        $query->execute();

        return $query->rowCount();
    }

    public function markNotFound(int $submissionId): void
    {
        $query = $this->database->prepare('UPDATE igdb_submission SET lookup_status = :status WHERE id = :id');
        $query->bindValue(':status', IgdbLookupStatus::NotFound->value, PDO::PARAM_INT);
        $query->bindValue(':id', $submissionId, PDO::PARAM_INT);
        $query->execute();
    }

    public function deleteForTrophyTitle(string $npCommunicationId, ?IgdbSubmissionKind $kind = null): int
    {
        $sql = 'DELETE FROM igdb_submission WHERE np_communication_id = :np';
        if ($kind !== null) {
            $sql .= ' AND kind = :kind';
        }

        $query = $this->database->prepare($sql);
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        if ($kind !== null) {
            $query->bindValue(':kind', $kind->value, PDO::PARAM_INT);
        }
        $query->execute();

        return $query->rowCount();
    }

    /**
     * Deletes the submissions for a list that named this game, whether already
     * looked up (resolved id) or still waiting with the same numeric id.
     */
    public function deleteProposals(string $npCommunicationId, int $igdbGameId): int
    {
        $query = $this->database->prepare(
            <<<'SQL'
            DELETE FROM igdb_submission
            WHERE
                np_communication_id = :np
                AND (proposed_igdb_id = :igdb_game_id OR igdb_reference = :id_reference)
            SQL
        );
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->bindValue(':id_reference', IgdbReference::forId($igdbGameId)->toStorage(), PDO::PARAM_STR);
        $query->execute();

        return $query->rowCount();
    }

    /**
     * Deletes submissions whose IGDB reference could not be found.
     */
    public function deleteNotFound(string $npCommunicationId): int
    {
        $query = $this->database->prepare(
            'DELETE FROM igdb_submission WHERE np_communication_id = :np AND lookup_status = :status'
        );
        $query->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':status', IgdbLookupStatus::NotFound->value, PDO::PARAM_INT);
        $query->execute();

        return $query->rowCount();
    }

    public function countTrophyTitlesWithSubmissions(): int
    {
        $query = $this->database->prepare('SELECT COUNT(DISTINCT np_communication_id) FROM igdb_submission');
        $query->execute();

        return (int) $query->fetchColumn();
    }
}
