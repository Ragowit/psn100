<?php

declare(strict_types=1);

namespace PSN100\Cron;

final readonly class PlayerRankingCronJob implements CronJobInterface
{
    public function __construct(private PlayerRankingUpdater $playerRankingUpdater)
    {
    }

    #[\Override]
    public function run(): void
    {
        $this->playerRankingUpdater->recalculate();
    }
}
