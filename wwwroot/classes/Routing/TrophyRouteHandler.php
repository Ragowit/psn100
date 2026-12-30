<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PSN100\PsnOnlineIdValidator;
use PSN100\RouteResult;
use PSN100\TrophyRepository;

/**
 * The list of trophies, or a trophy's page, such as /trophy/123-trophy-name or /trophy/123-trophy-name/PlayerName.
 */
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
        $trophySegment = $segments[0] ?? '';

        if ($trophySegment === '') {
            return RouteResult::include('trophies.php');
        }

        $trophy = $this->trophyRepository->findBySegment($trophySegment);

        if ($trophy === null) {
            return RouteResult::notFound();
        }

        $trophyPlayer = null;
        $onlineId = $segments[1] ?? '';

        if (PsnOnlineIdValidator::isValidOnlineId($onlineId)) {
            $trophyPlayer = $this->trophyRepository->findPlayer($trophy, $onlineId);

            if ($trophyPlayer === null) {
                return RouteResult::redirect($trophy->getPath());
            }
        }

        return RouteResult::include('trophy.php', ['trophy' => $trophy, 'trophyPlayer' => $trophyPlayer]);
    }
}
