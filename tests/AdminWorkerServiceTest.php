<?php

declare(strict_types=1);

use PSN100\Admin\CommandExecutionResult;
use PSN100\Admin\CommandExecutorInterface;
use PSN100\Admin\Worker;
use PSN100\Admin\WorkerCredentialField;
use PSN100\Admin\WorkerService;
use PSN100\Admin\WorkerSortDirection;
use PSN100\Admin\WorkerSortField;

require_once __DIR__ . '/MysqlTestCase.php';

final class AdminWorkerServiceTest extends MysqlTestCase
{
    private WorkerService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->exec(
            <<<'SQL'
            INSERT INTO setting (id, refresh_token, npsso, scanning, scan_start, scan_progress) VALUES
                (1, 'token-1', 'npsso-1', 'Hunter', '2026-01-02 09:00:00',
                    '{"title": "ASTRO BOT™", "npCommunicationId": "NPWR33010_00", "current": 2, "total": 8}'),
                (2, 'token-2', '', 'Trader', '2026-01-01 09:00:00', '{"title": "Reading the profile."}'),
                (3, '', 'npsso-3', '3', '2026-01-03 09:00:00', NULL)
            SQL
        );
        $this->service = new WorkerService($this->database);
    }

    public function testListsWhatTheWorkersAreDoing(): void
    {
        $this->assertSame(
            [
                [2, 'token-2', '', 'Trader', '2026-01-01 09:00', 'Reading the profile.', 0.0],
                [1, 'token-1', 'npsso-1', 'Hunter', '2026-01-02 09:00', 'ASTRO BOT™', 25.0],
                [3, '', 'npsso-3', '3', '2026-01-03 09:00', '', 0.0],
            ],
            array_map(
                static fn (Worker $worker): array => [
                    $worker->getId(),
                    $worker->getRefreshToken(),
                    $worker->getNpsso(),
                    $worker->getScanning(),
                    $worker->getScanStart()->format('Y-m-d H:i'),
                    $worker->getScanProgress()->text,
                    $worker->getScanProgress()->getPercentage(),
                ],
                $this->service->fetchWorkers()
            )
        );
    }

    public function testTheWorkersCanBeListedByNumber(): void
    {
        $this->assertSame(
            [3, 2, 1],
            array_map(
                static fn (Worker $worker): int => $worker->getId(),
                $this->service->fetchWorkers(WorkerSortField::Id, WorkerSortDirection::Desc)
            )
        );
    }

    public function testSavesWhatAWorkerLogsInWith(): void
    {
        $this->assertTrue($this->service->saveWorkerCredential(1, WorkerCredentialField::RefreshToken, 'new-token'));
        $this->assertTrue($this->service->saveWorkerCredential(1, WorkerCredentialField::Npsso, 'new-npsso'));
        // The same again, as when somebody saves the value that they have looked at.
        $this->assertTrue($this->service->saveWorkerCredential(1, WorkerCredentialField::Npsso, 'new-npsso'));
        $this->assertFalse($this->service->saveWorkerCredential(4, WorkerCredentialField::Npsso, 'new-npsso'));

        $this->assertSame(
            [[1, 'new-token', 'new-npsso'], [2, 'token-2', ''], [3, '', 'npsso-3']],
            $this->database
                ->query('SELECT id, refresh_token, npsso FROM setting ORDER BY id')
                ->fetchAll(PDO::FETCH_NUM)
        );
    }

    public function testReadsWhatAWorkerLogsInWith(): void
    {
        $this->assertSame('token-1', $this->service->fetchWorkerCredential(1, WorkerCredentialField::RefreshToken));
        $this->assertSame('npsso-1', $this->service->fetchWorkerCredential(1, WorkerCredentialField::Npsso));
        $this->assertSame('', $this->service->fetchWorkerCredential(2, WorkerCredentialField::Npsso));
        $this->assertSame(null, $this->service->fetchWorkerCredential(4, WorkerCredentialField::Npsso));
    }

    public function testRestartsTheRightProcesses(): void
    {
        $executor = new class implements CommandExecutorInterface {
            /** @var list<list<string>> */
            public array $commands = [];

            #[\Override]
            public function run(array $command): CommandExecutionResult
            {
                $this->commands[] = $command;

                return new CommandExecutionResult(1, 'No process found');
            }
        };
        $service = new WorkerService($this->database, $executor);

        $result = $service->restartWorker(3);
        (void) $service->restartAllWorkers();

        $this->assertSame(
            [false, 1, 'No process found'],
            [$result->isSuccessful(), $result->getExitCode(), $result->getOutput()]
        );
        $this->assertSame(
            [
                ['pkill', '-u', 'psn100', '-f', 'worker=3([^0-9]|$)'],
                ['pkill', '-u', 'psn100', '-f', '30th_minute.php'],
            ],
            $executor->commands
        );
    }
}
