<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\Database;
use PSN100\DatabaseConnectionLoss;
use SplFileObject;
use Throwable;

/**
 * Runs a cron job on a database connection of its own. When the connection is lost, the job starts over on a new one.
 */
final readonly class CronJobRunner
{
    private const string MEMORY_LIMIT = '512M';

    private const int FIRST_PAUSE_SECONDS = 3;
    private const int LONGEST_PAUSE_SECONDS = 60;

    /**
     * @param \Closure(): PDO $connector
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        private \Closure $connector = Database::fromEnvironment(...),
        private \Closure $sleeper = sleep(...),
    ) {
    }

    /**
     * Does nothing when the script is running already.
     *
     * @param string $script the file that cron starts. It is locked, so that there is no need for a file with a lock
     * @param \Closure(PDO): CronJobInterface $createJob
     */
    public function runAlone(string $script, \Closure $createJob): void
    {
        $file = new SplFileObject($script);

        // The lock is gone when the process ends, however that happens.
        if (!$file->flock(LOCK_EX | LOCK_NB)) {
            error_log(sprintf('%s is still running since the last time.', basename($script)));

            return;
        }

        $this->run($createJob);
    }

    /**
     * @param \Closure(PDO): CronJobInterface $createJob
     */
    public function run(\Closure $createJob): void
    {
        $this->raiseMemoryLimit();

        while (true) {
            $database = $this->connect();

            try {
                $createJob($database)->run();

                return;
            } catch (Throwable $exception) {
                if (!DatabaseConnectionLoss::isCause($exception)) {
                    throw $exception;
                }

                error_log(sprintf(
                    'A cron job lost its database connection and starts over: %s',
                    $exception->getMessage()
                ));
                ($this->sleeper)(self::FIRST_PAUSE_SECONDS);
            }
        }
    }

    private function connect(): PDO
    {
        $pause = self::FIRST_PAUSE_SECONDS;

        while (true) {
            try {
                return ($this->connector)();
            } catch (Throwable $exception) {
                error_log(sprintf(
                    'A cron job can not connect to the database, and tries again in %d seconds: %s',
                    $pause,
                    ($exception->getPrevious() ?? $exception)->getMessage()
                ));
                ($this->sleeper)($pause);
                $pause = min($pause * 2, self::LONGEST_PAUSE_SECONDS);
            }
        }
    }

    /**
     * PHP's own limit is meant for web pages, and too low for players with very many games.
     */
    private function raiseMemoryLimit(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        // A limit of -1 is none at all.
        if ($limit > 0 && $limit < ini_parse_quantity(self::MEMORY_LIMIT)) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }
    }
}
