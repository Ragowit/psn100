<?php

declare(strict_types=1);

namespace PSN100\Cron;

use InvalidArgumentException;
use PDO;

final readonly class ThirtyMinuteCronJobApplication
{
    private function __construct(
        private CronJobEntryPoint $entryPoint,
        private CronJobCliArguments $cliArguments,
    ) {
    }

    /**
     * @param list<string> $argv
     */
    #[\NoDiscard]
    public static function fromGlobals(string $rootDirectory, array $argv = []): self
    {
        $entryPoint = CronJobEntryPoint::create($rootDirectory);
        $cliArguments = CronJobCliArguments::fromArgv($argv);

        return new self($entryPoint, $cliArguments);
    }

    public function run(): void
    {
        CronCliAccessGuard::requireCliExecution();

        $workerId = $this->cliArguments->getWorkerId();
        if ($workerId <= 0) {
            throw new InvalidArgumentException(sprintf(
                'Worker ID must be greater than zero. Received: %d',
                $workerId
            ));
        }

        $this->entryPoint->runWithFactory(
            static fn (PDO $database): CronJobInterface => new ThirtyMinuteCronJob($database, $workerId)
        );
    }
}
