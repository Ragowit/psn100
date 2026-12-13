<?php

declare(strict_types=1);

require_once __DIR__ . '/Worker.php';
require_once __DIR__ . '/WorkerCredentialField.php';
require_once __DIR__ . '/CommandExecutionResult.php';
require_once __DIR__ . '/CommandExecutorInterface.php';
require_once __DIR__ . '/SystemCommandExecutor.php';
require_once __DIR__ . '/WorkerRestartRequestExecutor.php';
require_once __DIR__ . '/WorkerSortField.php';
require_once __DIR__ . '/WorkerSortDirection.php';

final readonly class WorkerService
{
    private CommandExecutorInterface $commandExecutor;

    private const string WORKER_USERNAME = 'psn100';

    private const string WORKER_SCRIPT = '30th_minute.php';

    public function __construct(
        final private PDO $database,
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
        $query = sprintf(
            'SELECT id, refresh_token, npsso, scanning, scan_start, scan_progress FROM setting ORDER BY %s %s',
            $orderBy->toSqlColumn(),
            $direction->toSqlKeyword()
        );

        $statement = $this->database->query($query);

        if ($statement === false) {
            return [];
        }

        $workers = [];

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            $refreshToken = (string) ($row['refresh_token'] ?? '');
            $npsso = (string) ($row['npsso'] ?? '');
            $scanning = (string) ($row['scanning'] ?? '');
            $scanStartRaw = (string) ($row['scan_start'] ?? '');
            $scanProgressValue = $row['scan_progress'] ?? null;

            try {
                $scanStart = new DateTimeImmutable($scanStartRaw ?: '1970-01-01 00:00:00');
            } catch (Exception $exception) {
                $scanStart = new DateTimeImmutable('1970-01-01 00:00:00');
            }

            $scanProgress = $this->decodeScanProgress(
                is_string($scanProgressValue) ? $scanProgressValue : null
            );

            $workers[] = new Worker($id, $refreshToken, $npsso, $scanning, $scanStart, $scanProgress);
        }

        return $workers;
    }

    private function decodeScanProgress(?string $value): ?WorkerScanProgress
    {
        return WorkerScanProgress::fromJson($value);
    }

    public function updateWorkerNpsso(int $workerId, #[\SensitiveParameter] string $npsso): bool
    {
        $statement = $this->database->prepare('UPDATE setting SET npsso = :npsso WHERE id = :id');

        if ($statement === false) {
            return false;
        }

        $statement->bindValue(':npsso', $npsso, PDO::PARAM_STR);
        $statement->bindValue(':id', $workerId, PDO::PARAM_INT);

        $statement->execute();

        return $statement->rowCount() > 0;
    }

    public function updateWorkerRefreshToken(int $workerId, #[\SensitiveParameter] string $refreshToken): bool
    {
        $statement = $this->database->prepare('UPDATE setting SET refresh_token = :refresh_token WHERE id = :id');

        if ($statement === false) {
            return false;
        }

        $statement->bindValue(':refresh_token', $refreshToken, PDO::PARAM_STR);
        $statement->bindValue(':id', $workerId, PDO::PARAM_INT);

        $statement->execute();

        return $statement->rowCount() > 0;
    }

    public function fetchWorkerCredential(int $workerId, WorkerCredentialField $field): ?string
    {
        $query = match ($field) {
            WorkerCredentialField::RefreshToken => 'SELECT refresh_token FROM setting WHERE id = :id',
            WorkerCredentialField::Npsso => 'SELECT npsso FROM setting WHERE id = :id',
        };

        $statement = $this->database->prepare($query);

        if ($statement === false) {
            return null;
        }

        $statement->bindValue(':id', $workerId, PDO::PARAM_INT);
        $statement->execute();

        $credential = $statement->fetchColumn();

        if ($credential === false) {
            return null;
        }

        return (string) $credential;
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
