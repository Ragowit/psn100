<?php

declare(strict_types=1);

require_once __DIR__ . '/NavigationSection.php';
require_once __DIR__ . '/NavigationState.php';

final readonly class NavigationMenuItem
{
    public function __construct(private string $label, private string $href, private bool $active)
    {
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getHref(): string
    {
        return $this->href;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getLinkCssClass(): string
    {
        return 'nav-link' . ($this->active ? ' active' : '');
    }

    public function getAriaCurrentValue(): ?string
    {
        return $this->active ? 'page' : null;
    }
}
