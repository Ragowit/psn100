<?php

declare(strict_types=1);

use PSN100\Admin\CommandExecutionResult;
use PSN100\Admin\CommandExecutorInterface;
use PSN100\Admin\WorkerRestartRequestExecutor;

final class WorkerRestartRequestExecutorTest extends TestCase
{
    private string $spoolDirectory = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->spoolDirectory = sys_get_temp_dir() . '/psn100-worker-restart-' . bin2hex(random_bytes(4));
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach (glob($this->spoolDirectory . '/*') ?: [] as $file) {
            @unlink($file);
        }

        if (is_dir($this->spoolDirectory)) {
            @rmdir($this->spoolDirectory);
        }
    }

    public function testResolveTargetMapsWorkerServiceCommands(): void
    {
        $this->assertSame('all', WorkerRestartRequestExecutor::resolveTarget(['pkill', '-u', 'psn100', '-f', '30th_minute.php']));
        $this->assertSame('3', WorkerRestartRequestExecutor::resolveTarget(['pkill', '-u', 'psn100', '-f', 'worker=3([^0-9]|$)']));
        $this->assertSame('17', WorkerRestartRequestExecutor::resolveTarget(['pkill', '-u', 'psn100', '-f', 'worker=17([^0-9]|$)']));
    }

    public function testResolveTargetRejectsOtherCommands(): void
    {
        $this->assertSame(null, WorkerRestartRequestExecutor::resolveTarget(['pkill', '-u', 'root', '-f', '30th_minute.php']));
        $this->assertSame(null, WorkerRestartRequestExecutor::resolveTarget(['pkill', '-u', 'psn100', '-f', 'php']));
        $this->assertSame(null, WorkerRestartRequestExecutor::resolveTarget(['pkill', '-u', 'psn100', '-f', 'worker=0([^0-9]|$)']));
        $this->assertSame(null, WorkerRestartRequestExecutor::resolveTarget(['kill', '-u', 'psn100', '-f', '30th_minute.php']));
        $this->assertSame(null, WorkerRestartRequestExecutor::resolveTarget(['pkill', '-u', 'psn100', '-f']));
    }

    public function testFallsBackToDirectExecutionWithoutSpoolDirectory(): void
    {
        $fallback = $this->createRecordingExecutor(new CommandExecutionResult(1, ''));
        $executor = new WorkerRestartRequestExecutor($this->spoolDirectory, 0.2, $fallback);

        $result = $executor->run(['pkill', '-u', 'psn100', '-f', '30th_minute.php']);

        $this->assertSame(1, $result->getExitCode());
        $this->assertSame([['pkill', '-u', 'psn100', '-f', '30th_minute.php']], $fallback->commands);
    }

    public function testQueuesRequestAndIgnoresStaleResult(): void
    {
        mkdir($this->spoolDirectory, 0700);
        file_put_contents($this->spoolDirectory . '/result', "0\n40\n");
        $fallback = $this->createRecordingExecutor(new CommandExecutionResult(9, 'unexpected'));
        $executor = new WorkerRestartRequestExecutor($this->spoolDirectory, 0.3, $fallback);

        $result = $executor->run(['pkill', '-u', 'psn100', '-f', 'worker=5([^0-9]|$)']);

        $this->assertSame([], $fallback->commands);
        $this->assertSame(2, $result->getExitCode(), 'A stale result from before the request must not be used.');
    }

    public function testReportsTimeoutWhenHelperDoesNotAnswer(): void
    {
        mkdir($this->spoolDirectory, 0700);
        $executor = new WorkerRestartRequestExecutor($this->spoolDirectory, 0.2, $this->createRecordingExecutor(new CommandExecutionResult(0, '')));

        $result = $executor->run(['pkill', '-u', 'psn100', '-f', '30th_minute.php']);

        $this->assertSame(2, $result->getExitCode());
        $this->assertStringContainsString('not confirmed', $result->getOutput());
        $this->assertFalse(is_file($this->spoolDirectory . '/request'), 'An unconsumed request must be withdrawn.');
    }

    public function testConcurrentRequestIsRejectedWhileAnotherIsInProgress(): void
    {
        mkdir($this->spoolDirectory, 0700);
        $heldLock = fopen($this->spoolDirectory . '/lock', 'c');
        $this->assertTrue(is_resource($heldLock) && flock($heldLock, LOCK_EX | LOCK_NB));

        try {
            $executor = new WorkerRestartRequestExecutor($this->spoolDirectory, 0.2, $this->createRecordingExecutor(new CommandExecutionResult(0, '')));
            $result = $executor->run(['pkill', '-u', 'psn100', '-f', 'worker=1([^0-9]|$)']);
        } finally {
            flock($heldLock, LOCK_UN);
            fclose($heldLock);
        }

        $this->assertSame(2, $result->getExitCode());
        $this->assertStringContainsString('in progress', $result->getOutput());
        $this->assertFalse(is_file($this->spoolDirectory . '/request'), 'No request may be queued without the lock.');
    }

    private function createRecordingExecutor(CommandExecutionResult $result): CommandExecutorInterface
    {
        return new class ($result) implements CommandExecutorInterface {
            /** @var list<array<int, string>> */
            public array $commands = [];

            public function __construct(private readonly CommandExecutionResult $result)
            {
            }

            #[\Override]
            public function run(array $command): CommandExecutionResult
            {
                $this->commands[] = $command;

                return $this->result;
            }
        };
    }
}
