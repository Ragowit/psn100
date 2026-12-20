<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;
use PDO;

/**
 * Picks trophy lists for automatic IGDB matching and remembers each attempt,
 * so lists without a fitting IGDB game are only retried now and then.
 */
final readonly class IgdbMatchRepository
{
    /** trophy_title_meta.status for lists merged into another list. */
    private const int STATUS_MERGED = 2;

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
        $query->bindValue(':merged', self::STATUS_MERGED, PDO::PARAM_INT);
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
        $ownTransaction = !$this->database->inTransaction();
        if ($ownTransaction) {
            $this->database->beginTransaction();
        }

        try {
            $delete = $this->database->prepare('DELETE FROM igdb_match_attempt WHERE np_communication_id = :np');
            $delete->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
            $delete->execute();

            $insert = $this->database->prepare(
                <<<'SQL'
                INSERT INTO igdb_match_attempt (np_communication_id, result, matching_games, attempted_at)
                VALUES (:np, :result, :matching_games, :attempted_at)
                SQL
            );
            $insert->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
            $insert->bindValue(':result', $result->value, PDO::PARAM_INT);
            $insert->bindValue(':matching_games', min($matchingGames, 255), PDO::PARAM_INT);
            $insert->bindValue(':attempted_at', $attemptedAt->format('Y-m-d H:i:s'), PDO::PARAM_STR);
            $insert->execute();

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
}
