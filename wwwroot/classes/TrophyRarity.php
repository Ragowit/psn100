<?php

declare(strict_types=1);

namespace PSN100;

final readonly class TrophyRarity
{
    public function __construct(
        private ?string $percentage,
        private string $label,
        private ?string $cssClass,
        private bool $unobtainable,
    ) {
    }

    public function getPercentage(): ?string
    {
        return $this->percentage;
    }

    public function hasPercentage(): bool
    {
        return $this->percentage !== null && $this->percentage !== '';
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getCssClass(): ?string
    {
        return $this->cssClass;
    }

    public function isUnobtainable(): bool
    {
        return $this->unobtainable;
    }

    #[\NoDiscard]
    public function renderSpan(string $separator = '<br>', bool $includePercentWhenUnobtainable = false): string
    {
        $parts = [];

        if (!$this->unobtainable || $includePercentWhenUnobtainable) {
            if ($this->percentage !== null && $this->percentage !== '') {
                $parts[] = Html::escape($this->percentage) . '%';
            }
        }

        $parts[] = Html::escape($this->label);

        $classAttribute = '';
        if ($this->cssClass !== null && $this->cssClass !== '') {
            $classAttribute = ' class="' . Html::escape($this->cssClass) . '"';
        }

        return '<span' . $classAttribute . '>' . implode($separator, $parts) . '</span>';
    }
}
