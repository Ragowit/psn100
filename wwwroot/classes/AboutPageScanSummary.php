<?php

declare(strict_types=1);

namespace PSN100;

final readonly class AboutPageScanSummary
{
    public function __construct(
        private int $scannedPlayers,
        private int $newPlayers,
    ) {
    }

    #[\NoDiscard]
    public function getScannedPlayers(): int
    {
        return $this->scannedPlayers;
    }

    #[\NoDiscard]
    public function getNewPlayers(): int
    {
        return $this->newPlayers;
    }
}
