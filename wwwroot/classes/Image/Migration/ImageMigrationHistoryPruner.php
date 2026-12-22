<?php

declare(strict_types=1);

namespace PSN100\Image\Migration;

use DateInterval;
use DateTimeImmutable;
use PDO;

/**
 * Phase 5 (optional): deletes history snapshots that are identical to the snapshot
 * before them for the same title.
 *
 * After variants are merged, a snapshot that only recorded an icon "change" becomes an
 * exact copy of its predecessor. The history page already hides such snapshots; this
 * removes the rows (group and trophy history follow through ON DELETE CASCADE) and the
 * matching GAME_HISTORY_SNAPSHOT changelog entry, recorded in the same transaction as
 * the snapshot, so the changelog no longer lists them either.
 */
final readonly class ImageMigrationHistoryPruner
{
    private const int CHANGELOG_TOLERANCE_SECONDS = 10;

    /**
     * @param \Closure(string): void $output
     */
    public function __construct(
        private PDO $database,
        private \Closure $output,
    ) {
    }

    /**
     * @return array{titles: int, snapshots: int, duplicates: int, changelog: int}
     */
    public function prune(bool $apply, ?int $limitTitles = null): array
    {
        $query = $this->database->prepare(
            'SELECT trophy_title_id FROM trophy_title_history GROUP BY trophy_title_id HAVING COUNT(*) > 1 ORDER BY '
            . 'trophy_title_id'
        );
        $query->execute();
        $titleIds = $query->fetchAll(PDO::FETCH_COLUMN);

        $titles = 0;
        $snapshots = 0;
        $duplicates = 0;
        $changelog = 0;

        foreach ($titleIds as $titleId) {
            if ($limitTitles !== null && $titles >= $limitTitles) {
                break;
            }

            $titles++;
            $history = $this->snapshotSignatures((int) $titleId);
            $snapshots += count($history);
            $previousSignature = null;

            foreach ($history as $snapshot) {
                if ($snapshot['signature'] !== $previousSignature) {
                    $previousSignature = $snapshot['signature'];
                    continue;
                }

                $duplicates++;
                if ($apply) {
                    $changelog += $this->deleteSnapshot((int) $titleId, $snapshot['id'], $snapshot['discovered_at']);
                }
            }

            if ($titles % 1000 === 0) {
                ($this->output)(sprintf('  %d titles checked, %d duplicate snapshots', $titles, $duplicates));
            }
        }

        ($this->output)(sprintf(
            '  %d titles, %d snapshots, %s %d duplicate snapshots (%d changelog entries)',
            $titles,
            $snapshots,
            $apply ? 'deleted' : 'would delete',
            $duplicates,
            $changelog,
        ));

        return ['titles' => $titles, 'snapshots' => $snapshots, 'duplicates' => $duplicates, 'changelog' => $changelog];
    }

    /**
     * Chronological snapshots of one title with a signature of their full contents.
     *
     * @return list<array{id: int, discovered_at: string, signature: string}>
     */
    private function snapshotSignatures(int $titleId): array
    {
        $query = $this->database->prepare(
            'SELECT id, detail, icon_url, set_version, discovered_at
            FROM trophy_title_history WHERE trophy_title_id = :title_id
            ORDER BY discovered_at, id'
        );
        $query->bindValue(':title_id', $titleId, PDO::PARAM_INT);
        $query->execute();
        /** @var list<array<string, mixed>> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $groups = $this->childSignatures(
            'SELECT title_history_id, group_id, name, detail, icon_url FROM trophy_group_history WHERE '
            . 'title_history_id IN (%s) ORDER BY title_history_id, group_id',
            $ids,
        );
        $trophies = $this->childSignatures(
            'SELECT title_history_id, group_id, order_id, name, detail, icon_url, progress_target_value FROM '
            . 'trophy_history WHERE title_history_id IN (%s) ORDER BY title_history_id, group_id, order_id',
            $ids,
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'discovered_at' => (string) $row['discovered_at'],
            'signature' => md5(serialize([
                $row['detail'],
                $row['icon_url'],
                $row['set_version'],
                $groups[(int) $row['id']] ?? '',
                $trophies[(int) $row['id']] ?? '',
            ])),
        ], $rows);
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function childSignatures(string $sql, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $query = $this->database->prepare(sprintf($sql, implode(',', array_fill(0, count($ids), '?'))));
        foreach (array_values($ids) as $index => $id) {
            $query->bindValue($index + 1, $id, PDO::PARAM_INT);
        }
        $query->execute();

        $rowsById = [];
        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
            $historyId = (int) $row['title_history_id'];
            unset($row['title_history_id']);
            $rowsById[$historyId][] = array_map(
                static fn (mixed $value): ?string => $value === null ? null : (string) $value,
                $row,
            );
        }

        return array_map(static fn (array $rows): string => md5(serialize($rows)), $rowsById);
    }

    private function deleteSnapshot(int $titleId, int $historyId, string $discoveredAt): int
    {
        $this->database->beginTransaction();

        try {
            $delete = $this->database->prepare('DELETE FROM trophy_title_history WHERE id = :id');
            $delete->bindValue(':id', $historyId, PDO::PARAM_INT);
            $delete->execute();

            $removedChange = 0;
            $changeId = $this->findChangelogEntry($titleId, $discoveredAt);
            if ($changeId !== null) {
                $deleteChange = $this->database->prepare('DELETE FROM psn100_change WHERE id = :id');
                $deleteChange->bindValue(':id', $changeId, PDO::PARAM_INT);
                $deleteChange->execute();
                $removedChange = 1;
            }

            $this->database->commit();

            return $removedChange;
        } catch (\Throwable $exception) {
            $this->database->rollBack();

            throw $exception;
        }
    }

    private function findChangelogEntry(int $titleId, string $discoveredAt): ?int
    {
        $moment = new DateTimeImmutable($discoveredAt);
        $tolerance = new DateInterval('PT' . self::CHANGELOG_TOLERANCE_SECONDS . 'S');

        $query = $this->database->prepare(
            "SELECT id, time FROM psn100_change
            WHERE change_type = 'GAME_HISTORY_SNAPSHOT' AND param_1 = :title_id AND time BETWEEN :low AND :high"
        );
        $query->bindValue(':title_id', $titleId, PDO::PARAM_INT);
        $query->bindValue(':low', $moment->sub($tolerance)->format('Y-m-d H:i:s'), PDO::PARAM_STR);
        $query->bindValue(':high', $moment->add($tolerance)->format('Y-m-d H:i:s'), PDO::PARAM_STR);
        $query->execute();

        $closest = null;
        $closestDistance = PHP_INT_MAX;
        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
            $distance = abs((new DateTimeImmutable((string) $row['time']))->getTimestamp() - $moment->getTimestamp());
            if ($distance < $closestDistance) {
                $closest = (int) $row['id'];
                $closestDistance = $distance;
            }
        }

        return $closest;
    }
}
