<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PDO;
use PSN100\ScanProgress;

final readonly class WorkerService
{
    private CommandExecutorInterface $commandExecutor;

    private const string WORKER_USERNAME = 'psn100';

    private const string WORKER_SCRIPT = '30th_minute.php';

    public function __construct(
        private PDO $database,
        ?CommandExecutorInterface $commandExecutor = null,
    ) {
        $this->commandExecutor = $commandExecutor ?? new WorkerRestartRequestExecutor();
    }

    /**
     * @return list<Worker>
     */
    public function fetchWorkers(
        WorkerSortField $orderBy = WorkerSortField::ScanStart,
        WorkerSortDirection $direction = WorkerSortDirection::Asc,
    ): array {
        $query = $this->database->prepare(sprintf(
            'SELECT id, refresh_token, npsso, scanning, scan_start, scan_progress FROM setting ORDER BY %s %s',
            $orderBy->toSqlColumn(),
            $direction->toSqlKeyword()
        ));
        $query->execute();

        return array_map(
            static fn (array $row): Worker => new Worker(
                (int) $row['id'],
                $row['refresh_token'],
                $row['npsso'],
                $row['scanning'],
                new DateTimeImmutable($row['scan_start']),
                ScanProgress::fromJson($row['scan_progress'])
            ),
            array_values($query->fetchAll(PDO::FETCH_ASSOC))
        );
    }

    /**
     * @return bool False when there is no such worker.
     */
    public function saveWorkerCredential(
        int $workerId,
        WorkerCredentialField $field,
        #[\SensitiveParameter] string $credential,
    ): bool {
        $query = $this->database->prepare(
            sprintf('UPDATE setting SET %s = :credential WHERE id = :worker_id', $field->value)
        );
        $query->bindValue(':credential', $credential, PDO::PARAM_STR);
        $query->bindValue(':worker_id', $workerId, PDO::PARAM_INT);
        $query->execute();

        // MySQL doesn't count a row that had the same value already.
        return $query->rowCount() === 1 || $this->fetchWorkerCredential($workerId, $field) !== null;
    }

    public function fetchWorkerCredential(int $workerId, WorkerCredentialField $field): ?string
    {
        $query = $this->database->prepare(
            sprintf('SELECT %s FROM setting WHERE id = :worker_id', $field->value)
        );
        $query->bindValue(':worker_id', $workerId, PDO::PARAM_INT);
        $query->execute();
        $credential = $query->fetchColumn();

        return is_string($credential) ? $credential : null;
    }

    public function restartWorker(int $workerId): CommandExecutionResult
    {
        return $this->commandExecutor->run([
            'pkill',
            '-u',
            self::WORKER_USERNAME,
            '-f',
            sprintf('worker=%d([^0-9]|$)', $workerId),
        ]);
    }

    public function restartAllWorkers(): CommandExecutionResult
    {
        return $this->commandExecutor->run([
            'pkill',
            '-u',
            self::WORKER_USERNAME,
            '-f',
            self::WORKER_SCRIPT,
        ]);
    }
}
