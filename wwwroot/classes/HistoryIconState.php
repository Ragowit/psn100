<?php

declare(strict_types=1);

namespace PSN100;

enum HistoryIconState: string
{
    case Previous = 'previous';
    case Current = 'current';

    public function borderClass(): string
    {
        return $this === self::Previous ? 'border-danger' : 'border-success';
    }
}
