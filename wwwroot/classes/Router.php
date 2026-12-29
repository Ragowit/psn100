<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Routing\GameRouteHandler;
use PSN100\Routing\HomeRouteHandler;
use PSN100\Routing\LeaderboardRouteHandler;
use PSN100\Routing\PlayerRouteHandler;
use PSN100\Routing\RouteHandlerInterface;
use PSN100\Routing\SimpleRouteHandler;
use PSN100\Routing\TrophyRouteHandler;

class Router
{
    public function __construct(
        private readonly GameRepository $gameRepository,
        private readonly TrophyRepository $trophyRepository,
        private readonly PlayerRepository $playerRepository,
    ) {
    }

    #[\NoDiscard]
    public function dispatch(string $requestUri): RouteResult
    {
        $path = trim(RequestUriPath::fromUri($requestUri), '/');

        if ($path === '') {
            return new HomeRouteHandler('home.php')->handle([]);
        }

        $segments = explode('/', $path);
        $route = RouteName::tryFrom($segments[0]);

        return $route === null
            ? RouteResult::notFound()
            : $this->getHandler($route)->handle(array_slice($segments, 1));
    }

    private function getHandler(RouteName $route): RouteHandlerInterface
    {
        return match ($route) {
            RouteName::About => new SimpleRouteHandler('about.php', '/about/'),
            RouteName::Avatar => new SimpleRouteHandler('avatars.php', '/avatar/'),
            RouteName::Changelog => new SimpleRouteHandler('changelog.php', '/changelog/'),
            RouteName::Game => new GameRouteHandler($this->gameRepository, $route, 'game.php', 'games.php'),
            RouteName::GameHistory => new GameRouteHandler($this->gameRepository, $route, 'game_history.php'),
            RouteName::GameIgdb => new GameRouteHandler($this->gameRepository, $route, 'game_igdb.php'),
            RouteName::GameLeaderboard, RouteName::GameRecentPlayers
                => new GameRouteHandler($this->gameRepository, $route, 'game_players.php'),
            RouteName::Leaderboard => new LeaderboardRouteHandler(),
            RouteName::Player => new PlayerRouteHandler($this->playerRepository),
            RouteName::Privacy => new SimpleRouteHandler('privacy.php', '/privacy/'),
            RouteName::Trophy => new TrophyRouteHandler($this->trophyRepository),
        };
    }
}
