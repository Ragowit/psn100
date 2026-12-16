<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;

final readonly class PlayerQueueSummary
{
    public function __construct(
        private int $totalEntries,
        private int $distinctIpAddresses,
        private ?DateTimeImmutable $oldestRequestTime,
    ) {
    }

    public function getTotalEntries(): int
    {
        return $this->totalEntries;
    }

    public function getDistinctIpAddresses(): int
    {
        return $this->distinctIpAddresses;
    }

    public function getOldestRequestTime(): ?DateTimeImmutable
    {
        return $this->oldestRequestTime;
    }
}
