<?php

declare(strict_types=1);

namespace PSN100;

/**
 * How the game leaderboard ranks players: by progress (first to reach it wins ties),
 * or by the shortest time from first to last trophy among players at 100%.
 */
enum GameLeaderboardSort: string
{
    case Progress = 'progress';
    case Fastest = 'fastest';

    #[\NoDiscard]
    public static function fromMixed(mixed $value): self
    {
        if (!is_string($value)) {
            return self::Progress;
        }

        return self::tryFrom($value |> trim(...) |> strtolower(...)) ?? self::Progress;
    }
}
