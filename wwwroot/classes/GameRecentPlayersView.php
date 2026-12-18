<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Which players the recent players list shows: everyone by latest activity,
 * or only players at 100% by the date of their last trophy.
 */
enum GameRecentPlayersView: string
{
    case All = 'all';
    case Completed = 'completed';

    #[\NoDiscard]
    public static function fromMixed(mixed $value): self
    {
        if (!is_string($value)) {
            return self::All;
        }

        return self::tryFrom($value |> trim(...) |> strtolower(...)) ?? self::All;
    }
}
