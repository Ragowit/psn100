<?php

declare(strict_types=1);

namespace PSN100\Cron;

use InvalidArgumentException;
use PDO;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use PSN100\TrophyHistoryRecorder;

final readonly class ThirtyMinuteCronJobApplication
{
    private function __construct(
        private CronJobEntryPoint $entryPoint,
        private CronJobCliArguments $cliArguments,
    ) {
    }

    /**
     * @param array<int, string>|string[] $argv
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

        $this->entryPoint->runWithFactory(function (PDO $database) use ($workerId): CronJobInterface {
            $trophyCalculator = new TrophyCalculator($database);
            $logger = new Psn100Logger($database);
            $historyRecorder = new TrophyHistoryRecorder($database, $logger);

            return new ThirtyMinuteCronJob($database, $trophyCalculator, $logger, $historyRecorder, $workerId);
        }, true);
    }
}
