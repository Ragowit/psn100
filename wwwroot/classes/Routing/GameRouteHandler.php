<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PSN100\GameRepository;
use PSN100\PsnOnlineIdValidator;
use PSN100\RouteResult;

final readonly class GameRouteHandler implements RouteHandlerInterface
{
    public function __construct(
        private GameRepository $gameRepository,
        private string $includeFile,
        private string $redirectPath,
        private ?string $missingSegmentInclude = null,
    ) {
    }

    /**
     * @param list<string> $segments
     */
    #[\Override]
    public function handle(array $segments): RouteResult
    {
        if ((array_first($segments) ?? '') === '') {
            if ($this->missingSegmentInclude !== null) {
                return RouteResult::include($this->missingSegmentInclude);
            }

            return RouteResult::redirect($this->redirectPath);
        }

        $gameSegment = array_first($segments);
        $gameId = $this->gameRepository->findIdFromSegment($gameSegment);
        $segments = array_slice($segments, 1);

        if ($gameId === null) {
            return RouteResult::redirect($this->redirectPath);
        }

        $playerSegment = array_first($segments);
        $player = is_string($playerSegment) && PsnOnlineIdValidator::isValidOnlineId($playerSegment)
            ? $playerSegment
            : null;

        return RouteResult::include(
            $this->includeFile,
            [
                'gameId' => $gameId,
                'player' => $player,
            ]
        );
    }
}
