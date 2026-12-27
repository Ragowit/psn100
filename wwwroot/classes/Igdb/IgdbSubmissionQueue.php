<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;

/**
 * Reads the open visitor submissions for the admin queue, grouped per trophy list.
 */
final readonly class IgdbSubmissionQueue
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Number of trophy lists with at least one open submission.
     */
    #[\NoDiscard]
    public function countOpen(): int
    {
        $query = $this->database->prepare('SELECT COUNT(DISTINCT np_communication_id) FROM igdb_submission');
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * @return list<IgdbSubmissionQueueEntry> oldest first
     */
    public function findOpen(int $limit = 100): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                s.np_communication_id,
                s.kind,
                s.igdb_reference,
                s.proposed_igdb_id,
                s.igdb_name,
                s.igdb_url,
                s.igdb_platforms,
                s.lookup_status,
                s.created_at,
                tt.id AS game_id,
                tt.`name` AS game_name,
                tt.platform,
                l.igdb_game_id AS linked_igdb_id,
                g.`name` AS linked_igdb_name,
                g.url AS linked_igdb_url,
                (
                    SELECT COUNT(*) FROM igdb_rejection r
                    WHERE r.np_communication_id = s.np_communication_id AND r.igdb_game_id = s.proposed_igdb_id
                ) AS rejected_before
            FROM
                igdb_submission s
                JOIN trophy_title tt ON tt.np_communication_id = s.np_communication_id
                LEFT JOIN igdb_link l ON l.np_communication_id = s.np_communication_id
                LEFT JOIN igdb_game g ON g.id = l.igdb_game_id
            WHERE
                s.np_communication_id IN (
                    SELECT np_communication_id FROM (
                        SELECT np_communication_id, MIN(id) AS first_id
                        FROM igdb_submission
                        GROUP BY np_communication_id
                        ORDER BY first_id
                        LIMIT :limit
                    ) AS oldest
                )
            ORDER BY
                s.id
            SQL
        );
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();

        /** @var array<string, array{row: array<string, mixed>, proposals: array<string, IgdbSubmissionProposal>, noMatch: int}> $groups */
        $groups = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $np = (string) $row['np_communication_id'];
            $groups[$np] ??= ['row' => $row, 'proposals' => [], 'noMatch' => 0];

            if ((string) $row['igdb_reference'] === '') {
                $groups[$np]['noMatch']++;
                continue;
            }

            $status = IgdbLookupStatus::from((int) $row['lookup_status']);
            $proposedId = $row['proposed_igdb_id'] === null ? null : (int) $row['proposed_igdb_id'];
            $key = $proposedId !== null ? 'id:' . $proposedId : (string) $row['igdb_reference'];
            $existing = $groups[$np]['proposals'][$key] ?? null;
            $reference = IgdbReference::fromStorage((string) $row['igdb_reference']);

            $existingIsResolved = $existing?->lookupStatus === IgdbLookupStatus::Found;
            if ($existing !== null && $existingIsResolved && $status !== IgdbLookupStatus::Found) {
                // A newer vote for an already looked-up game: keep the known name and buttons.
                $groups[$np]['proposals'][$key] = new IgdbSubmissionProposal(
                    $existing->igdbGameId,
                    $existing->reference,
                    $existing->igdbName,
                    $existing->igdbUrl,
                    $existing->igdbPlatforms,
                    $existing->lookupStatus,
                    $existing->count + 1,
                    $existing->rejectedBefore,
                );
                continue;
            }

            $groups[$np]['proposals'][$key] = new IgdbSubmissionProposal(
                $proposedId,
                $reference?->toDisplay() ?? (string) $row['igdb_reference'],
                $row['igdb_name'] === null ? null : (string) $row['igdb_name'],
                (string) ($row['igdb_url'] ?? ''),
                (string) ($row['igdb_platforms'] ?? ''),
                $status,
                ($existing->count ?? 0) + 1,
                (int) $row['rejected_before'] > 0,
            );
        }

        $entries = [];
        foreach ($groups as $np => $group) {
            $row = $group['row'];
            $proposals = array_values($group['proposals']);
            usort(
                $proposals,
                static fn(IgdbSubmissionProposal $a, IgdbSubmissionProposal $b): int => $b->count <=> $a->count
            );

            $entries[] = new IgdbSubmissionQueueEntry(
                $np,
                (int) $row['game_id'],
                (string) $row['game_name'],
                (string) $row['platform'],
                $row['linked_igdb_id'] === null ? null : (int) $row['linked_igdb_id'],
                $row['linked_igdb_name'] === null ? null : (string) $row['linked_igdb_name'],
                $row['linked_igdb_url'] === null ? null : (string) $row['linked_igdb_url'],
                $proposals,
                $group['noMatch'],
                (string) $row['created_at'],
            );
        }

        return $entries;
    }
}
