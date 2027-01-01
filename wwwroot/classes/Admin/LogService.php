<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PSN100\Paginator;

final readonly class LogService
{
    private LogMessageRenderer $renderer;

    public function __construct(private PDO $database)
    {
        $this->renderer = new LogMessageRenderer($database);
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
        /** @var list<array{id: int, time: string, message: string}> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $timeZone = new DateTimeZone('UTC');

        return array_map(
            static fn (array $row, string $messageHtml): LogEntry => new LogEntry(
                $row['id'],
                new DateTimeImmutable($row['time'], $timeZone),
                $messageHtml
            ),
            $rows,
            $this->renderer->render(array_column($rows, 'message'))
        );
    }

    /**
     * @param non-empty-list<int> $ids
     * @return int how many of them there were
     */
    public function deleteEntries(array $ids): int
    {
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $statement = $this->database->prepare("DELETE FROM log WHERE id IN ({$placeholders})");
        $statement->execute($ids);

        return $statement->rowCount();
    }
}
