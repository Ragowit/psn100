<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\CommandExecutionResult;
use PSN100\Admin\CommandExecutorInterface;
use PSN100\Admin\Worker;
use PSN100\Admin\WorkerPage;
use PSN100\Admin\WorkerPageResult;
use PSN100\Admin\WorkerService;
use PSN100\Admin\WorkerSortField;

require_once __DIR__ . '/MysqlTestCase.php';

final class AdminWorkerPageTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->exec(
            "INSERT INTO setting (id, refresh_token, npsso, scanning, scan_start) VALUES
            (1, 'token-1', 'npsso-1', 'Hunter', '2026-01-02 09:00:00'),
            (2, 'token-2', 'npsso-2', 'Trader', '2026-01-01 09:00:00')"
        );
    }

    public function testTheListCanBeSorted(): void
    {
        $sorted = [
            // The one that started first is the most likely to have stopped.
            [[], [2, 1], ['?sort=id&direction=asc', ''], ['?sort=scan_start&direction=desc', ' ▲']],
            [
                ['sort' => 'id', 'direction' => 'desc'],
                [2, 1],
                ['?sort=id&direction=asc', ' ▼'],
                ['?sort=scan_start&direction=asc', ''],
            ],
            [
                ['sort' => 'id'],
                [1, 2],
                ['?sort=id&direction=desc', ' ▲'],
                ['?sort=scan_start&direction=asc', ''],
            ],
        ];

        foreach ($sorted as [$query, $workerIds, $idLink, $scanStartLink]) {
            $result = $this->createPage()->handle($query, new AdminRequest('GET', []));

            $this->assertSame(
                [$workerIds, $idLink, $scanStartLink, null, null],
                [
                    array_map(static fn (Worker $worker): int => $worker->getId(), $result->getWorkers()),
                    self::describeLink($result, WorkerSortField::Id),
                    self::describeLink($result, WorkerSortField::ScanStart),
                    $result->getSuccessMessage(),
                    $result->getErrorMessage(),
                ]
            );
        }
    }

    public function testSavesWhatAWorkerLogsInWith(): void
    {
        $forms = [
            [['action' => 'update_npsso', 'npsso' => ' new '], 'Worker NPSSO updated successfully.', null],
            [['action' => 'update_npsso', 'npsso' => 'new'], 'Worker NPSSO updated successfully.', null],
            [['action' => 'update_npsso', 'npsso' => ''], null, 'The NPSSO cannot be empty.'],
            [
                ['action' => 'update_npsso', 'npsso' => str_repeat('a', 65)],
                null,
                'The NPSSO must be 64 characters or fewer.',
            ],
            [
                ['action' => 'update_refresh_token', 'refresh_token' => 'fresh'],
                'Worker refresh token updated successfully.',
                null,
            ],
            [
                ['action' => 'update_refresh_token', 'refresh_token' => str_repeat('a', 37)],
                null,
                'The refresh token must be 36 characters or fewer.',
            ],
            [['action' => 'update_npsso', 'npsso' => 'new', 'worker_id' => '9'], null, 'There is no worker #9.'],
            [['action' => 'update_npsso', 'npsso' => 'new', 'worker_id' => 'x'], null, 'Invalid worker selected.'],
        ];

        foreach ($forms as [$fields, $successMessage, $errorMessage]) {
            $this->assertMessages($successMessage, $errorMessage, $fields + ['worker_id' => '1']);
        }

        $this->assertSame(
            [['fresh', 'new'], ['token-2', 'npsso-2']],
            $this->database->query('SELECT refresh_token, npsso FROM setting ORDER BY id')->fetchAll(PDO::FETCH_NUM)
        );
    }

    public function testTellsHowARestartWent(): void
    {
        $one = ['action' => 'restart_worker', 'worker_id' => '1'];
        $all = ['action' => 'restart_all_workers'];

        $this->assertMessages('Worker #1 restart signal sent successfully. Done', null, $one, 0, 'Done');
        $this->assertMessages(
            null,
            'No running process matched worker #1. It may already be stopped.',
            $one,
            1
        );
        $this->assertMessages(null, 'Unable to restart worker #1 (exit code 2). Broken', $one, 2, 'Broken');
        $this->assertMessages(null, 'Invalid worker selected for restart.', ['worker_id' => '0'] + $one);

        $this->assertMessages('All workers received the restart signal.', null, $all);
        $this->assertMessages(
            null,
            'No worker processes matched the restart request. They may already be stopped.',
            $all,
            1
        );
        $this->assertMessages(null, 'Unable to restart all workers (exit code 2). Broken', $all, 2, 'Broken');

        $this->assertMessages(null, 'Unsupported action requested.', ['action' => 'delete']);
    }

    public function testThePageDoesNotContainWhatTheWorkersLogInWith(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/admin/workers.php');

        $this->assertStringContainsString('WorkerCredentialMasker::mask', $source);
        $this->assertFalse(str_contains($source, 'getRefreshToken(), ENT_QUOTES'));
        $this->assertFalse(str_contains($source, 'getNpsso(), ENT_QUOTES'));
    }

    /**
     * @param array<string, string> $fields
     */
    private function assertMessages(
        ?string $successMessage,
        ?string $errorMessage,
        array $fields,
        int $exitCode = 0,
        string $output = '',
    ): void {
        $result = $this->createPage($exitCode, $output)->handle([], new AdminRequest('POST', $fields));

        $this->assertSame([$successMessage, $errorMessage], [$result->getSuccessMessage(), $result->getErrorMessage()]);
        $this->assertCount(2, $result->getWorkers());
    }

    private function createPage(int $exitCode = 0, string $output = ''): WorkerPage
    {
        $executor = new class (new CommandExecutionResult($exitCode, $output)) implements CommandExecutorInterface {
            public function __construct(private readonly CommandExecutionResult $result)
            {
            }

            #[\Override]
            public function run(array $command): CommandExecutionResult
            {
                return $this->result;
            }
        };

        return new WorkerPage(new WorkerService($this->database, $executor));
    }

    /**
     * @return array{string|null, string|null} the address, and the arrow
     */
    private static function describeLink(WorkerPageResult $result, WorkerSortField $field): array
    {
        $link = $result->getSortLink($field);

        return [$link?->getUrl(), $link?->getIndicator()];
    }
}
