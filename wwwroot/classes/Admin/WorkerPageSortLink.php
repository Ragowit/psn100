<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class WorkerPageSortLink
{
    public function __construct(
        private string $url,
        private string $indicator,
    ) {
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getIndicator(): string
    {
        return $this->indicator;
    }
}
