<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;
use PDO;
use PSN100\GameAvailabilityStatus;

/**
 * Picks trophy lists for automatic IGDB matching and remembers each attempt,
 * so lists without a fitting IGDB game are only retried now and then.
 */
final readonly class IgdbMatchRepository
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Unlinked lists that were never tried, or last tried before $retryBefore.
     * Untried lists come first, most owned first.
     *
     * @return list<IgdbMatchCandidate>
     */
    public function findDue(int $limit, DateTimeImmutable $retryBefore): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                tt.np_communication_id,
                tt.`name`,
                tt.platform
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
                LEFT JOIN igdb_link l ON l.np_communication_id = tt.np_communication_id
                LEFT JOIN igdb_match_attempt a ON a.np_communication_id = tt.np_communication_id
            WHERE
                l.np_communication_id IS NULL
                AND ttm.status <> :merged
                AND (a.np_communication_id IS NULL OR a.attempted_at < :retry_before)
                AND NOT EXISTS (
                    SELECT 1 FROM igdb_submission s WHERE s.np_communication_id = tt.np_communication_id
                )
            ORDER BY
                CASE WHEN a.np_communication_id IS NULL THEN 0 ELSE 1 END,
                ttm.owners DESC,
                tt.id
            LIMIT :limit
            SQL
        );
        $query->bindValue(':merged', GameAvailabilityStatus::MERGED->value, PDO::PARAM_INT);
        $query->bindValue(':retry_before', $retryBefore->format('Y-m-d H:i:s'), PDO::PARAM_STR);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();

        $candidates = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $candidates[] = new IgdbMatchCandidate(
                (string) $row['np_communication_id'],
                (string) $row['name'],
                (string) $row['platform'],
            );
        }

        return $candidates;
    }

    public function record(
        string $npCommunicationId,
        IgdbMatchResult $result,
        int $matchingGames,
        DateTimeImmutable $attemptedAt
    ): void {
        $query = $this->database->prepare(
            <<<'SQL'
            INSERT INTO igdb_match_attempt (np_communication_id, result, matching_games, attempted_at)
            VALUES (:np_communication_id, :result, :matching_games, :attempted_at) AS new
            ON DUPLICATE KEY UPDATE
                result = new.result,
                matching_games = new.matching_games,
                attempted_at = new.attempted_at
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':result', $result->value, PDO::PARAM_INT);
        $query->bindValue(':matching_games', min($matchingGames, 255), PDO::PARAM_INT);
        $query->bindValue(':attempted_at', $attemptedAt->format('Y-m-d H:i:s'), PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Makes an unlinked list due at once, for when its name or platform has been corrected.
     */
    public function forget(string $npCommunicationId): void
    {
        $query = $this->database->prepare(
            <<<'SQL'
            DELETE a
            FROM igdb_match_attempt a
            LEFT JOIN igdb_link l ON l.np_communication_id = a.np_communication_id
            WHERE a.np_communication_id = :np_communication_id AND l.np_communication_id IS NULL
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }
}
