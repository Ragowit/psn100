<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Which games are obsolete, and which games to play instead of them. Everything here belongs in a transaction.
 */
final readonly class ObsoleteGames
{
    private ChangelogWriter $changelog;

    public function __construct(private PDO $database)
    {
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * Makes a game obsolete, and another one its replacement.
     */
    public function add(int $gameId, int $replacementId): void
    {
        $query = $this->database->prepare(
            'SELECT ttm.np_communication_id, ttm.status, ttm.obsolete_ids
            FROM trophy_title tt
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE tt.id = :id
            FOR UPDATE OF ttm'
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();
        /** @var array<string, int|string|null> $game */
        $game = $query->fetch(PDO::FETCH_ASSOC);
        $status = GameAvailabilityStatus::fromInt((int) $game['status']);

        $this->save(
            (string) $game['np_communication_id'],
            $status->asObsolete(),
            // A game that wasn't obsolete can have ids from an earlier time when it was.
            [...($status->isObsolete() ? self::parseIds($game['obsolete_ids']) : []), $replacementId]
        );
        $this->changelog->add($status->asObsolete()->changeType(), $gameId);
    }

    /**
     * Gives a version that is going to be a game of its own the status of its merged game, and the same replacements. A
     * version that has been given another status than merged keeps it.
     */
    public function copyStatus(string $mergedGame, string $version): void
    {
        $query = $this->database->prepare(
            'SELECT np_communication_id, status, obsolete_ids
            FROM trophy_title_meta
            WHERE np_communication_id IN (:merged_game, :version)
            FOR UPDATE'
        );
        $query->bindValue(':merged_game', $mergedGame, PDO::PARAM_STR);
        $query->bindValue(':version', $version, PDO::PARAM_STR);
        $query->execute();
        /** @var array<string, array<string, int|string|null>> $games */
        $games = $query->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

        if ((int) $games[$version]['status'] !== GameAvailabilityStatus::MERGED->value) {
            return;
        }

        $status = GameAvailabilityStatus::fromInt((int) $games[$mergedGame]['status']);
        $this->save(
            $version,
            // The details page lets an admin choose any status, but nobody would find the version if it stayed merged.
            $status === GameAvailabilityStatus::MERGED ? GameAvailabilityStatus::NORMAL : $status,
            $status->isObsolete() ? self::parseIds($games[$mergedGame]['obsolete_ids']) : []
        );
    }

    /**
     * Gives the games that one game replaces other replacements.
     *
     * @return list<int> the obsolete games that don't have any replacement afterwards
     */
    public function moveReplacement(int $replacementId, int ...$newReplacementIds): array
    {
        $query = $this->database->prepare(
            'SELECT tt.id, ttm.np_communication_id, ttm.status, ttm.obsolete_ids
            FROM trophy_title_meta ttm
            JOIN trophy_title tt ON tt.np_communication_id = ttm.np_communication_id
            WHERE CAST(:replacement_id AS UNSIGNED) MEMBER OF (ttm.obsolete_ids_json)
            ORDER BY tt.id
            FOR UPDATE OF ttm'
        );
        $query->bindValue(':replacement_id', $replacementId, PDO::PARAM_INT);
        $query->execute();
        $update = $this->database->prepare(
            'UPDATE trophy_title_meta SET obsolete_ids = ? WHERE np_communication_id = ?'
        );
        $withoutReplacement = [];

        /** @var array<string, int|string> $game */
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $game) {
            $ids = array_diff(
                [...self::parseIds($game['obsolete_ids']), ...array_values($newReplacementIds)],
                [$replacementId, $game['id']]
            );
            $update->execute([self::formatIds($ids), $game['np_communication_id']]);

            if ($ids === [] && GameAvailabilityStatus::fromInt((int) $game['status'])->isObsolete()) {
                $withoutReplacement[] = (int) $game['id'];
            }
        }

        return $withoutReplacement;
    }

    /**
     * @param array<int> $replacementIds
     */
    private function save(string $npCommunicationId, GameAvailabilityStatus $status, array $replacementIds): void
    {
        $query = $this->database->prepare(
            'UPDATE trophy_title_meta
            SET status = :status, obsolete_ids = :obsolete_ids
            WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':status', $status->value, PDO::PARAM_INT);
        $query->bindValue(':obsolete_ids', self::formatIds($replacementIds), PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * @return list<int>
     */
    private static function parseIds(int|string|null $ids): array
    {
        return array_map(intval(...), CommaSeparatedValues::parseTrimmed((string) $ids));
    }

    /**
     * @param array<int> $ids
     */
    private static function formatIds(array $ids): ?string
    {
        return $ids === [] ? null : implode(',', array_unique($ids));
    }
}
