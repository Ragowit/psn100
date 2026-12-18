<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\Game\GamePlayerProgress;

final readonly class GameRecentPlayersPage
{
    /**
     * @param GameRecentPlayer[] $recentPlayers
     * @param GamePlayerProgress|null $gamePlayer
     */
    private function __construct(
        private GameDetails $game,
        private GameHeaderData $gameHeaderData,
        private GameRecentPlayersFilter $filter,
        private array $recentPlayers,
        private ?string $playerAccountId,
        private ?GamePlayerProgress $gamePlayer,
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
        GameRecentPlayersService $recentPlayersService,
        GameHeaderService $gameHeaderService,
        int $gameId,
        ?string $player,
        array $queryParameters
    ): self {
        $game = $recentPlayersService->getGame($gameId);
        if ($game === null) {
            throw new GameNotFoundException('Game not found.');
        }

        $filter = GameRecentPlayersFilter::fromArray($queryParameters);

        $playerAccountId = null;
        $gamePlayer = null;
        if ($player !== null) {
            $playerAccountId = $recentPlayersService->getPlayerAccountId($player);

            if ($playerAccountId === null) {
                $gameIdValue = $game->getId();
                $gameName = $game->getName();

                throw new GameLeaderboardPlayerNotFoundException($gameIdValue, $gameName);
            }

            $gamePlayer = $recentPlayersService->getGamePlayer(
                $game->getNpCommunicationId(),
                $playerAccountId
            );
        }

        $recentPlayers = $recentPlayersService->getRecentPlayers(
            $game->getNpCommunicationId(),
            $filter,
            $filter->getView()
        );

        $gameHeaderData = $gameHeaderService->buildHeaderData($game);

        return new self(
            $game,
            $gameHeaderData,
            $filter,
            $recentPlayers,
            $playerAccountId,
            $gamePlayer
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

    public function getFilter(): GameRecentPlayersFilter
    {
        return $this->filter;
    }

    /**
     * @return GameRecentPlayer[]
     */
    public function getRecentPlayers(): array
    {
        return $this->recentPlayers;
    }

    public function getPlayerAccountId(): ?string
    {
        return $this->playerAccountId;
    }

    /**
     * @return GamePlayerProgress|null
     */
    public function getGamePlayer(): ?GamePlayerProgress
    {
        return $this->gamePlayer;
    }

    public function getGameSlug(Utility $utility): string
    {
        return $this->game->getId() . '-' . $utility->slugify($this->game->getName());
    }

    public function getPageTitle(): string
    {
        return $this->game->getName() . ' Recent Players ~ PSN 100%';
    }
}
