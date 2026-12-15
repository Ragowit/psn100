<?php

declare(strict_types=1);

namespace PSN100\Cron;

interface CronJobInterface
{
    public function run(): void;
}
