<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\Game\GameTrophyGroup;

final class GamePage
{
    private GameDetails $game;

    private GameHeaderData $headerData;

    private GameTrophySort $sort;

    private ?string $playerAccountId;

    private ?TrophyProgress $gamePlayer;

    /**
     * @var GameTrophyGroup[]
     */
    private array $trophyGroups = [];

    /**
     * @var array<string, TrophyProgress>|null
     */
    private ?array $trophyGroupPlayers = null;

    /**
     * @var array<string, list<PlayerTrophy>>|null
     */
    private ?array $trophiesByGroup = null;

    private ?string $playerOnlineId;

    /**
     * @param array<string, mixed> $queryParameters
     */
    public function __construct(
        private readonly GameService $gameService,
        private readonly GameHeaderService $gameHeaderService,
        int $gameId,
        array $queryParameters = [],
        ?string $playerOnlineId = null
    ) {
        $this->playerOnlineId = $playerOnlineId !== null ? trim($playerOnlineId) : null;

        $this->game = $this->loadGame($gameId);
        $this->headerData = $this->gameHeaderService->buildHeaderData($this->game);
        $this->sort = $this->gameService->resolveSort($queryParameters);
        $this->playerAccountId = $this->resolvePlayerAccountId();
        $this->gamePlayer = $this->playerAccountId !== null
            ? $this->gameService->getGamePlayer($this->game->npCommunicationId, $this->playerAccountId)
            : null;
    }

    private function loadGame(int $gameId): GameDetails
    {
        $game = $this->gameService->getGame($gameId);

        if ($game === null) {
            throw new GameNotFoundException('Game not found: ' . $gameId);
        }

        return $game;
    }

    private function resolvePlayerAccountId(): ?string
    {
        if ($this->playerOnlineId === null || $this->playerOnlineId === '') {
            return null;
        }

        $accountId = $this->gameService->getPlayerAccountId($this->playerOnlineId);

        if ($accountId === null) {
            throw new GameLeaderboardPlayerNotFoundException(
                $this->game->id,
                $this->game->name
            );
        }

        return $accountId;
    }

    public function getGame(): GameDetails
    {
        return $this->game;
    }

    public function getGameHeaderData(): GameHeaderData
    {
        return $this->headerData;
    }

    public function getSort(): GameTrophySort
    {
        return $this->sort;
    }

    public function getPlayerAccountId(): ?string
    {
        return $this->playerAccountId;
    }

    public function getGamePlayer(): ?TrophyProgress
    {
        return $this->gamePlayer;
    }

    /**
     * @return GameTrophyGroup[]
     */
    public function getTrophyGroups(): array
    {
        if ($this->trophyGroups === []) {
            $this->trophyGroups = $this->gameService->getTrophyGroups($this->game);
        }

        return $this->trophyGroups;
    }

    /**
     * What the player has earned of a trophy group, or null when no player is shown or the player has
     * not played the game.
     */
    public function getTrophyGroupPlayer(string $groupId): ?TrophyProgress
    {
        if ($this->playerAccountId === null || $this->gamePlayer === null) {
            return null;
        }

        $this->trophyGroupPlayers ??= $this->gameService->getTrophyGroupPlayers(
            $this->game->npCommunicationId,
            $this->playerAccountId
        );

        return $this->trophyGroupPlayers[$groupId] ?? null;
    }

    /**
     * @return list<PlayerTrophy>
     */
    public function getTrophies(string $groupId): array
    {
        $this->trophiesByGroup ??= $this->gameService->getTrophies($this->game, $this->playerAccountId, $this->sort);

        return $this->trophiesByGroup[$groupId] ?? [];
    }

    #[\NoDiscard]
    public function createMetaData(): PageMetaData
    {
        return (new PageMetaData())
            ->withTitle($this->game->name . ' Trophies')
            ->withDescription(
                $this->game->trophies->bronze . ' Bronze ~ '
                . $this->game->trophies->silver . ' Silver ~ '
                . $this->game->trophies->gold . ' Gold ~ '
                . $this->game->trophies->platinum . ' Platinum'
            )
            ->withImage($this->game->getIconPath())
            ->withUrl($this->game->getPath());
    }

    public function getPageTitle(): string
    {
        return $this->game->name . ' Trophies ~ PSN 100%';
    }
}
