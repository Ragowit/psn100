<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PSN100\Paginator;

final readonly class LogService
{
    public function __construct(
        private PDO $database,
        private LogEntryFormatter $formatter,
    ) {
    }

    public function countEntries(): int
    {
        $statement = $this->database->prepare('SELECT COUNT(*) FROM log');
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<LogEntry>
     */
    public function fetchEntries(Paginator $paginator): array
    {
        $statement = $this->database->prepare(
            'SELECT id, time, message FROM log ORDER BY id LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $statement->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array{id: int|string, time: string, message: string}> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $timeZone = new DateTimeZone('UTC');

        return array_map(
            fn (array $row): LogEntry => new LogEntry(
                (int) $row['id'],
                new DateTimeImmutable($row['time'], $timeZone),
                $this->formatter->format($row['message'])
            ),
            $rows
        );
    }

    public function deleteLogById(int $logId): bool
    {
        return $this->deleteLogsByIds([$logId]) > 0;
    }

    /**
     * @param list<int> $logIds
     */
    public function deleteLogsByIds(array $logIds): int
    {
        if ($logIds === []) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($logIds), '?'));
        $statement = $this->database->prepare("DELETE FROM log WHERE id IN ({$placeholders})");
        $statement->execute($logIds);

        return $statement->rowCount();
    }
}
