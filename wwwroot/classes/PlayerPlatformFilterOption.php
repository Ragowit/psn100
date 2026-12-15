<?php

declare(strict_types=1);

require_once __DIR__ . '/Platform.php';

readonly final class PlayerPlatformFilterOption
{
    public function __construct(
        private string $key,
        private string $label,
        private bool $selected
    ) {
    }

    public function getInputName(): string
    {
        return $this->key;
    }

    public function getInputId(): string
    {
        return 'filter' . strtoupper($this->key);
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function isSelected(): bool
    {
        return $this->selected;
    }
}
