<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PSN100\GameRepository;
use PSN100\PsnOnlineIdValidator;
use PSN100\RouteName;
use PSN100\RouteResult;

/**
 * A page of a game, such as /game/123-game-name or /game/123-game-name/PlayerName.
 */
final readonly class GameRouteHandler implements RouteHandlerInterface
{
    /**
     * @param ?string $listTemplate the page to show when the address names no game
     */
    public function __construct(
        private GameRepository $gameRepository,
        private RouteName $route,
        private string $template,
        private ?string $listTemplate = null,
    ) {
    }

    /**
     * @param list<string> $segments
     */
    #[\Override]
    public function handle(array $segments): RouteResult
    {
        $gameSegment = $segments[0] ?? '';

        if ($gameSegment === '') {
            return $this->listTemplate === null
                ? RouteResult::redirect(RouteName::Game->getPath() . '/')
                : RouteResult::include($this->listTemplate);
        }

        $game = $this->gameRepository->findBySegment($gameSegment);

        if ($game === null) {
            return RouteResult::notFound();
        }

        $gamePlayer = null;
        $onlineId = $segments[1] ?? '';

        if (PsnOnlineIdValidator::isValidOnlineId($onlineId)) {
            $gamePlayer = $this->gameRepository->findPlayer($game, $onlineId);

            if ($gamePlayer === null) {
                return RouteResult::redirect($this->route->getPath($game->getSlug()));
            }
        }

        return RouteResult::include(
            $this->template,
            ['route' => $this->route, 'game' => $game, 'gamePlayer' => $gamePlayer]
        );
    }
}
