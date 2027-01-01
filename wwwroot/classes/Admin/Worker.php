<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PSN100\ScanProgress;

final readonly class Worker
{
    public function __construct(
        private int $id,
        #[\SensitiveParameter]
        private string $refreshToken,
        #[\SensitiveParameter]
        private string $npsso,
        private string $scanning,
        private DateTimeImmutable $scanStart,
        private ScanProgress $scanProgress,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getNpsso(): string
    {
        return $this->npsso;
    }

    public function getRefreshToken(): string
    {
        return $this->refreshToken;
    }

    public function getScanning(): string
    {
        return $this->scanning;
    }

    public function getScanStart(): DateTimeImmutable
    {
        return $this->scanStart;
    }

    public function getScanProgress(): ScanProgress
    {
        return $this->scanProgress;
    }
}
