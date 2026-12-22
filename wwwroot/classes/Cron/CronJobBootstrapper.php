<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\Database;
use PSN100\DatabaseConnectionLoss;

final class CronJobBootstrapper
{
    private string $projectRoot;

    private const int INITIAL_RECONNECT_DELAY_SECONDS = 3;
    private const int MAX_RECONNECT_DELAY_SECONDS = 60;

    private ?\PDO $database = null;

    /** @var \Closure(): \PDO */
    private readonly \Closure $connector;

    /** @var \Closure(int): mixed */
    private readonly \Closure $sleeper;

    private function __construct(
        string $projectRoot,
        private readonly CronJobApplication $application,
        ?\Closure $connector,
        ?\Closure $sleeper,
    ) {
        $this->connector = $connector ?? static fn (): \PDO => Database::fromEnvironment($_ENV);
        $this->sleeper = $sleeper ?? sleep(...);
        $this->projectRoot = rtrim($projectRoot, '/\\');
    }

    /**
     * @param (\Closure(): \PDO)|null $connector
     * @param (\Closure(int): mixed)|null $sleeper
     */
    #[\NoDiscard]
    public static function create(
        string $projectRoot,
        ?CronJobApplication $application = null,
        ?\Closure $connector = null,
        ?\Closure $sleeper = null,
    ): self {
        return new self($projectRoot, $application ?? CronJobApplication::create(), $connector, $sleeper);
    }

    public function bootstrap(bool $loadComposerAutoload = false): void
    {
        CronCliAccessGuard::requireCliExecution();

        $this->application->configureEnvironment();

        if ($loadComposerAutoload) {
            $this->requireProjectFile('vendor/autoload.php');
        }

        $initScript = $this->getProjectFilePath('init.php');
        require $initScript;

        if (!isset($database)) {
            throw new \RuntimeException('The init script did not define a $database variable.');
        }

        if (!$database instanceof \PDO) {
            throw new \RuntimeException('The $database variable defined by the init script must be a PDO instance.');
        }

        $this->database = $database;
    }

    /**
     * @param callable(\PDO): CronJobInterface $jobFactory
     */
    public function run(callable $jobFactory): void
    {
        $database = $this->getDatabase();

        $this->application->run(static function () use ($jobFactory, $database): CronJobInterface {
            return $jobFactory($database);
        });
    }

    /**
     * Run a job that can safely start over: when its database connection is lost, connect
     * again and rerun it from the beginning on the new connection, for as long as it takes.
     *
     * @param callable(\PDO): CronJobInterface $jobFactory
     */
    public function runWithReconnect(callable $jobFactory): void
    {
        while (true) {
            try {
                $this->run($jobFactory);

                return;
            } catch (\Throwable $exception) {
                if (!DatabaseConnectionLoss::isCause($exception)) {
                    throw $exception;
                }

                error_log(sprintf(
                    'Cron job lost its database connection: %s. Reconnecting and starting over.',
                    $exception->getMessage()
                ));
                $this->database = $this->reconnect();
            }
        }
    }

    private function reconnect(): \PDO
    {
        $delay = self::INITIAL_RECONNECT_DELAY_SECONDS;

        while (true) {
            ($this->sleeper)($delay);

            try {
                return ($this->connector)();
            } catch (\Throwable $exception) {
                $delay = min($delay * 2, self::MAX_RECONNECT_DELAY_SECONDS);
                error_log(sprintf(
                    'Cron job could not reconnect to the database: %s. Retrying in %d seconds.',
                    $exception->getMessage(),
                    $delay
                ));
            }
        }
    }

    public function getDatabase(): \PDO
    {
        if (!$this->database instanceof \PDO) {
            throw new \RuntimeException(
                'CronJobBootstrapper::bootstrap() must be called before accessing the database.'
            );
        }

        return $this->database;
    }

    private function requireProjectFile(string $relativePath, bool $requireOnce = true): void
    {
        $fullPath = $this->getProjectFilePath($relativePath);
        if ($requireOnce) {
            require_once $fullPath;
            return;
        }

        require $fullPath;
    }

    private function getProjectFilePath(string $relativePath): string
    {
        return $this->projectRoot . '/' . ltrim($relativePath, '/\\');
    }
}
