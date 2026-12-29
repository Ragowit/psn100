<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;

final readonly class GameRecentPlayersPage
{
    /**
     * @param GameRecentPlayer[] $recentPlayers
     * @param TrophyProgress|null $gamePlayer
     */
    private function __construct(
        private GameDetails $game,
        private GameHeaderData $gameHeaderData,
        private GameRecentPlayersFilter $filter,
        private array $recentPlayers,
        private ?string $playerAccountId,
        private ?TrophyProgress $gamePlayer,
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
                $gameIdValue = $game->id;
                $gameName = $game->name;

                throw new GameLeaderboardPlayerNotFoundException($gameIdValue, $gameName);
            }

            $gamePlayer = $recentPlayersService->getGamePlayer(
                $game->npCommunicationId,
                $playerAccountId
            );
        }

        $recentPlayers = $recentPlayersService->getRecentPlayers(
            $game->npCommunicationId,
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
     * @return TrophyProgress|null
     */
    public function getGamePlayer(): ?TrophyProgress
    {
        return $this->gamePlayer;
    }

    public function getPageTitle(): string
    {
        return $this->game->name . ' Recent Players ~ PSN 100%';
    }
}
