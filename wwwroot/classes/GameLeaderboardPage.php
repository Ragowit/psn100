<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;

final readonly class GameLeaderboardPage
{
    /**
     * @param GameLeaderboardRow[] $rows
     */
    private function __construct(
        private GameDetails $game,
        private GameHeaderData $gameHeaderData,
        private GameLeaderboardFilter $filter,
        private Paginator $paginator,
        private array $rows,
        private ?string $playerAccountId,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParameters
     *
     * @throws GameNotFoundException
     * @throws GameLeaderboardPlayerNotFoundException
     */
    #[\NoDiscard]
    public static function create(
        GameLeaderboardService $leaderboardService,
        GameHeaderService $headerService,
        int $gameId,
        ?string $player,
        array $queryParameters
    ): self {
        $game = $leaderboardService->getGame($gameId);
        if ($game === null) {
            throw new GameNotFoundException('Game not found.');
        }

        $playerAccountId = null;
        if ($player !== null) {
            $playerAccountId = $leaderboardService->getPlayerAccountId($player);

            if ($playerAccountId === null) {
                $gameIdValue = $game->getId();
                $gameName = $game->getName();

                throw new GameLeaderboardPlayerNotFoundException($gameIdValue, $gameName);
            }
        }

        $filter = GameLeaderboardFilter::fromArray($queryParameters);
        $npCommunicationId = $game->getNpCommunicationId();
        $paginator = new Paginator(
            $filter->getPage(),
            $leaderboardService->getLeaderboardPlayerCount($npCommunicationId, $filter),
            GameLeaderboardService::PAGE_SIZE
        );
        $rows = $leaderboardService->getLeaderboardRows($npCommunicationId, $filter, $paginator);

        $gameHeaderData = $headerService->buildHeaderData($game);

        return new self(
            $game,
            $gameHeaderData,
            $filter,
            $paginator,
            $rows,
            $playerAccountId
        );
    }

    public function getGame(): GameDetails
    {
        return $this->game;
    }

    public function getGameHeaderData(): GameHeaderData
    {
        return $this->gameHeaderData;
    }

    public function getFilter(): GameLeaderboardFilter
    {
        return $this->filter;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }

    /**
     * @return GameLeaderboardRow[]
     */
    public function getRows(): array
    {
        return $this->rows;
    }

    public function getPlayerAccountId(): ?string
    {
        return $this->playerAccountId;
    }

    public function getPageTitle(): string
    {
        return $this->game->getName() . ' Leaderboard ~ PSN 100%';
    }

    public function getGameSlug(Utility $utility): string
    {
        return $this->game->getId() . '-' . $utility->slugify($this->game->getName());
    }
}
