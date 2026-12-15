<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class AdminNavigationItem
{
    public function __construct(
        private string $label,
        private string $href,
    ) {
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getHref(): string
    {
        return $this->href;
    }
}
