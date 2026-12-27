<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class AdminNavigationItem
{
    public function __construct(
        private string $label,
        private string $href,
        private ?AdminPendingTask $pendingTask = null,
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

    /**
     * The kind of work that waits for the admin on this page, or null when the page has none.
     */
    public function getPendingTask(): ?AdminPendingTask
    {
        return $this->pendingTask;
    }
}
