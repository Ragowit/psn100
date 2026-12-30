<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PSN100\PlayerPage;
use PSN100\PlayerRepository;
use PSN100\RouteResult;

/**
 * A page of a player, such as /player/PlayerName or /player/PlayerName/log.
 */
final readonly class PlayerRouteHandler implements RouteHandlerInterface
{
    public function __construct(private PlayerRepository $playerRepository)
    {
    }

    /**
     * @param list<string> $segments
     */
    #[\Override]
    public function handle(array $segments): RouteResult
    {
        $onlineId = rawurldecode($segments[0] ?? '');

        if ($onlineId === '') {
            return RouteResult::redirect('/leaderboard/trophy');
        }

        $player = $this->playerRepository->findByOnlineId($onlineId);

        if ($player === null) {
            return RouteResult::notFound();
        }

        $page = PlayerPage::tryFrom($segments[1] ?? '');

        if ($page === null) {
            return RouteResult::redirect(PlayerPage::Games->getPath($player->onlineId));
        }

        return RouteResult::include($page->getTemplate(), ['player' => $player, 'playerPage' => $page]);
    }
}
