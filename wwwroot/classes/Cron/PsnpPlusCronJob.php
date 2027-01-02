<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\Psn100Logger;
use PSN100\PsnpPlus\PsnpPlusClient;
use PSN100\PsnpPlus\PsnpPlusList;

/**
 * Downloads the list of PSNP+, so that the admin menu tells when there is something new on it. The notes on the game
 * pages come from it too.
 */
final readonly class PsnpPlusCronJob implements CronJobInterface
{
    private const int FIRST_PAUSE_SECONDS = 60;

    /** PSNP+ can be away for days, and every failure is a row in the log. */
    private const int LONGEST_PAUSE_SECONDS = 6 * 3600;

    private CronJobSteps $steps;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        private PDO $database,
        private PsnpPlusClient $client,
        \Closure $sleeper = sleep(...),
    ) {
        $this->steps = new CronJobSteps(
            'PSNP+ job',
            new Psn100Logger($database),
            $sleeper,
            self::FIRST_PAUSE_SECONDS,
            self::LONGEST_PAUSE_SECONDS
        );
    }

    #[\Override]
    public function run(): void
    {
        $this->steps->run(
            'downloading the list',
            fn () => new PsnpPlusList($this->database)->replace($this->client->fetchList())
        );
    }
}
