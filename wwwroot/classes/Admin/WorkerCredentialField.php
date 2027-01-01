<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * What a worker logs in to Sony with. The values are also the names of the columns.
 */
enum WorkerCredentialField: string
{
    case RefreshToken = 'refresh_token';
    case Npsso = 'npsso';

    public function label(): string
    {
        return match ($this) {
            self::RefreshToken => 'refresh token',
            self::Npsso => 'NPSSO',
        };
    }

    public function maxLength(): int
    {
        return match ($this) {
            self::RefreshToken => 36,
            self::Npsso => 64,
        };
    }

    #[\NoDiscard]
    public static function fromMixed(mixed $value): ?self
    {
        if (!is_string($value)) {
            return null;
        }

        return self::tryFrom($value);
    }
}
