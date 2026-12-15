<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PsnOnlineIdValidator;
use RouteResult;
use TrophyRepository;

require_once __DIR__ . '/../PsnOnlineIdValidator.php';
require_once __DIR__ . '/../TrophyRepository.php';

final readonly class TrophyRouteHandler implements RouteHandlerInterface
{
    public function __construct(
        private TrophyRepository $trophyRepository,
    ) {
    }

    /**
     * @param list<string> $segments
     */
    #[\Override]
    public function handle(array $segments): RouteResult
    {
        if ((array_first($segments) ?? '') === '') {
            return RouteResult::include('trophies.php');
        }

        $trophySegment = array_first($segments);
        $trophyId = $this->trophyRepository->findIdFromSegment($trophySegment);
        $segments = array_slice($segments, 1);

        if ($trophyId === null) {
            return RouteResult::redirect('/trophy/');
        }

        $playerSegment = array_first($segments);
        $player = is_string($playerSegment) && PsnOnlineIdValidator::isValidOnlineId($playerSegment)
            ? $playerSegment
            : null;

        return RouteResult::include(
            'trophy.php',
            [
                'trophyId' => $trophyId,
                'player' => $player,
            ]
        );
    }
}
