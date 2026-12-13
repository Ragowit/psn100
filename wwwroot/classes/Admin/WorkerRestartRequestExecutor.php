<?php

declare(strict_types=1);

require_once __DIR__ . '/CommandExecutionResult.php';
require_once __DIR__ . '/CommandExecutorInterface.php';
require_once __DIR__ . '/SystemCommandExecutor.php';

/**
 * Hands worker restart requests to a privileged helper instead of running pkill itself.
 *
 * On hosts where the web server runs in a confined SELinux domain (httpd_t), PHP-FPM can
 * neither see nor signal the cron-started worker processes, so a direct pkill matches
 * nothing. When the spool directory exists, the restart target ("all" or a worker id) is
 * written to it, a systemd path unit runs pkill outside the web domain, and the helper's
 * exit code and output are read back. Without the spool directory (development, other
 * hosts) the command runs directly as before. One request is handled at a time (flock).
 */
final readonly class WorkerRestartRequestExecutor implements CommandExecutorInterface
{
    public const string DEFAULT_SPOOL_DIRECTORY = '/var/lib/psn100-worker-restart';

    private const string WORKER_USERNAME = 'psn100';

    private const string ALL_WORKERS_PATTERN = '30th_minute.php';

    private CommandExecutorInterface $fallback;

    public function __construct(
        private string $spoolDirectory = self::DEFAULT_SPOOL_DIRECTORY,
        private float $timeoutSeconds = 10.0,
        ?CommandExecutorInterface $fallback = null,
    ) {
        $this->fallback = $fallback ?? new SystemCommandExecutor();
    }

    /**
     * @param array<int, string> $command
     */
    #[\Override]
    public function run(array $command): CommandExecutionResult
    {
        $target = self::resolveTarget($command);

        if ($target === null || !is_dir($this->spoolDirectory)) {
            return $this->fallback->run($command);
        }

        $lockHandle = $this->acquireLock();

        if ($lockHandle === null) {
            return new CommandExecutionResult(2, 'Another worker restart request is in progress. Try again in a moment.');
        }

        try {
            return $this->queueAndWait($target);
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * Serializes the whole enqueue/wait transaction across PHP processes, so concurrent
     * admin requests can neither overwrite each other's request nor read each other's result.
     *
     * @return resource|null
     */
    private function acquireLock()
    {
        $handle = @fopen($this->spoolDirectory . '/lock', 'c');

        if ($handle === false) {
            return null;
        }

        $deadline = microtime(true) + $this->timeoutSeconds;

        do {
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                return $handle;
            }

            usleep(100_000);
        } while (microtime(true) < $deadline);

        fclose($handle);

        return null;
    }

    private function queueAndWait(string $target): CommandExecutionResult
    {
        $requestPath = $this->spoolDirectory . '/request';
        $resultPath = $this->spoolDirectory . '/result';

        if (is_file($resultPath)) {
            @unlink($resultPath);
        }

        $temporaryPath = sprintf('%s/request.%s', $this->spoolDirectory, bin2hex(random_bytes(6)));

        if (@file_put_contents($temporaryPath, $target . "\n") === false || !@rename($temporaryPath, $requestPath)) {
            @unlink($temporaryPath);

            return new CommandExecutionResult(2, 'Unable to queue the restart request.');
        }

        $deadline = microtime(true) + $this->timeoutSeconds;

        do {
            clearstatcache(true, $resultPath);

            if (is_file($resultPath)) {
                $content = @file_get_contents($resultPath);
                @unlink($resultPath);

                if (is_string($content) && preg_match('/\A(\d+)\n(.*)\z/s', $content, $matches) === 1) {
                    return new CommandExecutionResult((int) $matches[1], trim($matches[2]));
                }

                return new CommandExecutionResult(2, 'The restart helper returned an unreadable result.');
            }

            usleep(100_000);
        } while (microtime(true) < $deadline);

        // Withdraw an unconsumed request so that it cannot be handled later for another caller.
        @unlink($requestPath);

        return new CommandExecutionResult(
            2,
            sprintf('The restart request was queued but not confirmed within %d seconds.', (int) ceil($this->timeoutSeconds))
        );
    }

    /**
     * Maps the pkill commands built by WorkerService to a helper request; anything else is null.
     *
     * @param array<int, string> $command
     */
    public static function resolveTarget(array $command): ?string
    {
        if (array_values($command) !== $command || count($command) !== 5) {
            return null;
        }

        [$binary, $userFlag, $user, $fullFlag, $pattern] = $command;

        if ($binary !== 'pkill' || $userFlag !== '-u' || $user !== self::WORKER_USERNAME || $fullFlag !== '-f') {
            return null;
        }

        if ($pattern === self::ALL_WORKERS_PATTERN) {
            return 'all';
        }

        if (preg_match('/\Aworker=([1-9][0-9]{0,3})\(\[\^0-9\]\|\$\)\z/', $pattern, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
