<?php

declare(strict_types=1);

namespace PSN100\History;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PSN100\TrophyGroupId;

/**
 * Finds what has changed in the trophy data of a game.
 *
 * TrophyHistoryRecorder saves all of it in each version, so that is found by comparing the versions.
 */
final readonly class GameHistory
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @return list<HistoryVersion> those in which something changed, the latest first
     */
    #[\NoDiscard]
    public function findVersions(int $gameId): array
    {
        $groups = $this->findGroups($gameId);
        $trophies = $this->findTrophies($gameId);
        $versions = [];
        $rowBefore = null;
        $rows = $this->fetchRows(
            'SELECT
                tth.id,
                tth.discovered_at,
                tth.set_version,
                tth.detail,
                tth.icon_url
            FROM
                trophy_title_history tth
            WHERE
                tth.trophy_title_id = :game_id
            ORDER BY
                tth.discovered_at,
                tth.id',
            $gameId
        );

        foreach ($rows as $row) {
            $version = new HistoryVersion(
                new DateTimeImmutable((string) $row['discovered_at'], new DateTimeZone('UTC')),
                HistoryValue::fromRows('set_version', $row, $rowBefore),
                HistoryValue::fromRows('detail', $row, $rowBefore),
                HistoryValue::fromRows('icon_url', $row, $rowBefore),
                $groups[(int) $row['id']] ?? [],
                $trophies[(int) $row['id']] ?? [],
            );
            $rowBefore = $row;

            if ($version->isChanged()) {
                $versions[] = $version;
            }
        }

        return array_reverse($versions);
    }

    /**
     * @return array<int, list<HistoryGroup>> the new and changed ones, by the id of the version
     */
    private function findGroups(int $gameId): array
    {
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
        $groups = [];
        $latestRows = [];
        $rows = $this->fetchRows(
            <<<SQL
            SELECT
                tgh.title_history_id,
                tgh.group_id,
                tgh.name,
                tgh.detail,
                tgh.icon_url
            FROM
                trophy_title_history tth
                JOIN trophy_group_history tgh ON tgh.title_history_id = tth.id
            WHERE
                tth.trophy_title_id = :game_id
            ORDER BY
                tth.discovered_at,
                tth.id,
                (tgh.group_id != {$defaultGroupId}),
                tgh.group_id
            SQL,
            $gameId
        );

        foreach ($rows as $row) {
            $groupId = (string) $row['group_id'];
            $group = HistoryGroup::fromRows($row, $latestRows[$groupId] ?? null);
            $latestRows[$groupId] = $row;

            if ($group->isNewOrChanged()) {
                $groups[(int) $row['title_history_id']][] = $group;
            }
        }

        return $groups;
    }

    /**
     * @return array<int, list<HistoryTrophy>> the new and changed ones, by the id of the version
     */
    private function findTrophies(int $gameId): array
    {
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
        $trophies = [];
        $latestRows = [];
        $rows = $this->fetchRows(
            <<<SQL
            SELECT
                th.title_history_id,
                th.group_id,
                th.order_id,
                th.name,
                th.detail,
                th.icon_url,
                th.progress_target_value,
                tm.status
            FROM
                trophy_title_history tth
                JOIN trophy_title tt ON tt.id = tth.trophy_title_id
                JOIN trophy_history th ON th.title_history_id = tth.id
                LEFT JOIN trophy t ON t.np_communication_id = tt.np_communication_id
                    AND t.order_id = th.order_id
                LEFT JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE
                tth.trophy_title_id = :game_id
            ORDER BY
                tth.discovered_at,
                tth.id,
                (th.group_id != {$defaultGroupId}),
                th.group_id,
                th.order_id
            SQL,
            $gameId
        );

        foreach ($rows as $row) {
            $key = "{$row['group_id']}:{$row['order_id']}";
            $trophy = HistoryTrophy::fromRows($row, $latestRows[$key] ?? null);
            $latestRows[$key] = $row;

            if ($trophy->isNewOrChanged()) {
                $trophies[(int) $row['title_history_id']][] = $trophy;
            }
        }

        return $trophies;
    }

    /**
     * @return array<array<string, string|int|null>>
     */
    private function fetchRows(string $sql, int $gameId): array
    {
        $query = $this->database->prepare($sql);
        $query->bindValue(':game_id', $gameId, PDO::PARAM_INT);
        $query->execute();

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
}
