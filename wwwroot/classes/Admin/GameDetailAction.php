<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum GameDetailAction: string
{
    case UpdateStatus = 'update-status';
    case UpdateDetail = 'update-detail';
    case UpdateIgdbLink = 'update-igdb-link';

    #[\NoDiscard]
    public static function tryFromMixed(mixed $value): ?self
    {
        if (!is_string($value)) {
            return null;
        }

        return self::tryFrom($value |> trim(...) |> strtolower(...));
    }
}
