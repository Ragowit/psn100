<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum WorkerSortField: string
{
    case Id = 'id';
    case ScanStart = 'scan_start';

    #[\NoDiscard]
    public static function fromMixed(mixed $value): self
    {
        if (!is_string($value)) {
            return self::ScanStart;
        }

        return self::tryFrom($value |> trim(...) |> strtolower(...)) ?? self::ScanStart;
    }

    #[\NoDiscard]
    public function toSqlColumn(): string
    {
        return $this->value;
    }
}
