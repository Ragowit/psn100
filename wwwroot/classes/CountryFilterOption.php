<?php

declare(strict_types=1);

namespace PSN100;

final readonly class CountryFilterOption
{
    public function __construct(
        private string $code,
        private string $name,
        private bool $selected,
    ) {
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isSelected(): bool
    {
        return $this->selected;
    }
}
