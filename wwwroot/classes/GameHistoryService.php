<?php

declare(strict_types=1);

namespace PSN100;

use DateTimeImmutable;
use Exception;
use PDO;
use PDOException;

final readonly class GameHistoryService
{
    private const int INVALID_HISTORY_ID = 0;

    public function __construct(private PDO $database)
    {
    }

    /**
     * @return array<int, array{
     *     historyId: int,
     *     discoveredAt: DateTimeImmutable,
     *     title: ?array{detail: ?string, icon_url: ?string, set_version: ?string},
     *     groups: array<int, array{group_id: string, name: ?string, detail: ?string, icon_url: ?string}>,
     *     trophies: array<int, array{
     *         group_id: string,
     *         order_id: int,
     *         name: ?string,
     *         detail: ?string,
     *         icon_url: ?string,
     *         progress_target_value: ?int,
     *         is_unobtainable: bool,
     *     }>
     * }>
     */
    public function getHistoryForGame(int $gameId): array
    {
        try {
            $query = $this->database->prepare(
                <<<'SQL'
                SELECT
                    id,
                    detail,
                    icon_url,
                    set_version,
                    discovered_at
                FROM
                    trophy_title_history
                WHERE
                    trophy_title_id = :game_id
                ORDER BY
                    discovered_at DESC,
                    id DESC
                SQL
            );
        } catch (PDOException $exception) {
            $this->logDatabaseError($exception, 'prepare history query');

            return [];
        }

        $query->bindValue(':game_id', $gameId, PDO::PARAM_INT);

        try {
            $query->execute();
        } catch (PDOException $exception) {
            $this->logDatabaseError($exception, 'execute history query');

            return [];
        }

        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        if ($rows === []) {
            return [];
        }

        $historyIds = array_map(
            static fn (array $row): int => self::toInt($row, 'id'),
            $rows
        );

        $groupChanges = $this->fetchGroupChanges($historyIds);
        $trophyChanges = $this->fetchTrophyChanges($historyIds);

        $history = [];
        foreach ($rows as $row) {
            $historyId = self::toInt($row, 'id');
            $title = [
                'detail' => self::toNullableString($row, 'detail'),
                'icon_url' => self::toNullableString($row, 'icon_url'),
                'set_version' => self::toNullableString($row, 'set_version'),
            ];

            if ($title['detail'] === null && $title['icon_url'] === null && $title['set_version'] === null) {
                $title = null;
            }

            $history[] = [
                'historyId' => $historyId,
                'discoveredAt' => $this->createDateTime($row['discovered_at'] ?? ''),
                'title' => $title,
                'groups' => $groupChanges[$historyId] ?? [],
                'trophies' => $trophyChanges[$historyId] ?? [],
            ];
        }

        return $history;
    }

    /**
     * @param array<int, int> $historyIds
     * @return array<int, array<int, array{group_id: string, name: ?string, detail: ?string, icon_url: ?string}>>
     */
    private function fetchGroupChanges(array $historyIds): array
    {
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
        $rows = $this->fetchRows(
            <<<SQL
            SELECT
                title_history_id,
                group_id,
                name,
                detail,
                icon_url
            FROM
                trophy_group_history
            WHERE
                title_history_id IN (%s)
            ORDER BY
                CASE WHEN group_id = {$defaultGroupId} THEN 0 ELSE 1 END,
                CASE WHEN group_id = {$defaultGroupId} THEN 0 ELSE group_id + 0 END,
                group_id
            SQL,
            $historyIds
        );

        $result = [];
        foreach ($rows as $row) {
            $historyId = self::toInt($row, 'title_history_id');
            $result[$historyId] ??= [];
            $result[$historyId][] = [
                'group_id' => self::toString($row, 'group_id'),
                'name' => self::toNullableString($row, 'name'),
                'detail' => self::toNullableString($row, 'detail'),
                'icon_url' => self::toNullableString($row, 'icon_url'),
            ];
        }

        return $result;
    }

    /**
     * @param array<int, int> $historyIds
     * @return array<int, array<int, array{
     *     group_id: string,
     *     order_id: int,
     *     name: ?string,
     *     detail: ?string,
     *     icon_url: ?string,
     *     progress_target_value: ?int,
     *     is_unobtainable: bool,
     * }>>
    */
    private function fetchTrophyChanges(array $historyIds): array
    {
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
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
                tm.status AS trophy_status
            FROM
                trophy_history th
                JOIN trophy_title_history tth ON tth.id = th.title_history_id
                JOIN trophy_title tt ON tt.id = tth.trophy_title_id
                LEFT JOIN trophy t ON t.np_communication_id = tt.np_communication_id
                    AND t.group_id = th.group_id
                    AND t.order_id = th.order_id
                LEFT JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE
                th.title_history_id IN (%s)
            ORDER BY
                CASE WHEN th.group_id = {$defaultGroupId} THEN 0 ELSE 1 END,
                CASE WHEN th.group_id = {$defaultGroupId} THEN 0 ELSE th.group_id + 0 END,
                th.order_id
            SQL,
            $historyIds
        );

        $result = [];
        foreach ($rows as $row) {
            $historyId = self::toInt($row, 'title_history_id');
            $result[$historyId] ??= [];
            $result[$historyId][] = [
                'group_id' => self::toString($row, 'group_id'),
                'order_id' => self::toInt($row, 'order_id'),
                'name' => self::toNullableString($row, 'name'),
                'detail' => self::toNullableString($row, 'detail'),
                'icon_url' => self::toNullableString($row, 'icon_url'),
                'progress_target_value' => self::toNullableInt($row, 'progress_target_value'),
                'is_unobtainable' => TrophyMetaStatus::fromMixed(self::toInt($row, 'trophy_status'))->isUnobtainable(),
            ];
        }

        return $result;
    }

    /**
     * @param array<int, int> $historyIds
     * @return array<int, array<string, mixed>>
     */
    private function fetchRows(string $sqlTemplate, array $historyIds): array
    {
        if ($historyIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($historyIds), '?'));
        $sql = sprintf($sqlTemplate, $placeholders);

        try {
            $query = $this->database->prepare($sql);
        } catch (PDOException $exception) {
            $this->logDatabaseError($exception, 'prepare related history query');

            return [];
        }

        foreach ($historyIds as $index => $historyId) {
            $query->bindValue($index + 1, $historyId, PDO::PARAM_INT);
        }

        try {
            $query->execute();
        } catch (PDOException $exception) {
            $this->logDatabaseError($exception, 'execute related history query');

            return [];
        }

        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    private function logDatabaseError(PDOException $exception, string $context): void
    {
        error_log(sprintf('GameHistoryService %s failed: %s', $context, $exception->getMessage()));
    }

    private function createDateTime(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (Exception $exception) {
            return new DateTimeImmutable('@0');
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toInt(array $row, string $key): int
    {
        return (int) ($row[$key] ?? self::INVALID_HISTORY_ID);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toNullableInt(array $row, string $key): ?int
    {
        if (!isset($row[$key])) {
            return null;
        }

        return (int) $row[$key];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toString(array $row, string $key): string
    {
        return (string) ($row[$key] ?? '');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toNullableString(array $row, string $key): ?string
    {
        return isset($row[$key]) ? (string) $row[$key] : null;
    }
}
