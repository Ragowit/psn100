<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PSN100\Leaderboard\Leaderboard;
use PSN100\RouteResult;

final readonly class LeaderboardRouteHandler implements RouteHandlerInterface
{
    /**
     * What the leaderboards were called before, for links from other sites.
     */
    private const array FORMER_NAMES = [
        'main' => Leaderboard::Trophy,
        'in-game-rarity' => Leaderboard::Difficulty,
    ];

    /**
     * @param list<string> $segments
     */
    #[\Override]
    public function handle(array $segments): RouteResult
    {
        $segment = array_first($segments) ?? '';
        $leaderboard = Leaderboard::tryFrom($segment);

        if ($leaderboard !== null) {
            return RouteResult::include('leaderboard.php', ['leaderboard' => $leaderboard]);
        }

        $formerName = self::FORMER_NAMES[$segment] ?? null;

        return RouteResult::redirect(
            $formerName === null ? Leaderboard::Trophy->getPath() : self::withQueryString($formerName->getPath())
        );
    }

    private static function withQueryString(string $path): string
    {
        $queryString = $_SERVER['QUERY_STRING'] ?? '';

        return is_string($queryString) && $queryString !== '' ? $path . '?' . $queryString : $path;
    }
}
