<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum WorkerCredentialField: string
{
    case RefreshToken = 'refresh_token';
    case Npsso = 'npsso';

    #[\NoDiscard]
    public static function fromMixed(mixed $value): ?self
    {
        if (!is_string($value)) {
            return null;
        }

        return self::tryFrom($value);
    }
}
