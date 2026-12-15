<?php

declare(strict_types=1);

require_once __DIR__ . '/PlayerNavigationSection.php';
require_once __DIR__ . '/PlayerRouteView.php';
require_once __DIR__ . '/PlayerUrlBuilder.php';
require_once __DIR__ . '/GameListSort.php';

final readonly class PlayerNavigationLink
{
    public function __construct(
        private string $label,
        private string $url,
        private bool $active,
    ) {
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getButtonCssClass(): string
    {
        return $this->active
            ? 'btn btn-primary active'
            : 'btn btn-outline-primary';
    }

    public function getAriaCurrent(): ?string
    {
        return $this->active ? 'page' : null;
    }
}
