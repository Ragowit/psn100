<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\Game\GamePlayerProgress;
use PSN100\Game\GameTrophyGroup;
use PSN100\Game\GameTrophyGroupPlayer;
use PSN100\Game\GameTrophyRow;

require_once __DIR__ . '/GameService.php';
require_once __DIR__ . '/GameHeaderService.php';
require_once __DIR__ . '/GameNotFoundException.php';
require_once __DIR__ . '/GameLeaderboardPlayerNotFoundException.php';
require_once __DIR__ . '/CommaSeparatedValues.php';
require_once __DIR__ . '/GameAvailabilityStatus.php';
require_once __DIR__ . '/GameStatusBadge.php';
require_once __DIR__ . '/TrophyGroupId.php';
require_once __DIR__ . '/TrophyType.php';
require_once __DIR__ . '/TrophyMetaStatus.php';
require_once __DIR__ . '/Html.php';
require_once __DIR__ . '/GameTrophySort.php';
require_once __DIR__ . '/PageMetaData.php';
require_once __DIR__ . '/Platform.php';
require_once __DIR__ . '/Utility.php';

final class GamePage
{
    private GameDetails $game;

    private GameHeaderData $headerData;

    private GameTrophySort $sort;

    private ?string $playerAccountId;

    private ?GamePlayerProgress $gamePlayer;

    /**
     * @var GameTrophyGroup[]
     */
    private array $trophyGroups = [];

    /**
     * @var array<string, GameTrophyGroupPlayer|null>
     */
    private array $trophyGroupPlayers = [];

    /**
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $trophiesByGroup = [];

    private ?string $playerOnlineId;

    /**
     * @param array<string, mixed> $queryParameters
     */
    public function __construct(
        private readonly GameService $gameService,
        private readonly GameHeaderService $gameHeaderService,
        private readonly Utility $utility,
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
            ? $this->gameService->getGamePlayer($this->game->getNpCommunicationId(), $this->playerAccountId)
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
                $this->game->getId(),
                $this->game->getName()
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

    public function getGamePlayer(): ?GamePlayerProgress
    {
        return $this->gamePlayer;
    }

    /**
     * @return GameTrophyGroup[]
     */
    public function getTrophyGroups(): array
    {
        if ($this->trophyGroups === []) {
            $usesPlayStation5Assets = $this->usesPlayStation5Assets();
            $this->trophyGroups = array_map(
                static fn (array $group) => GameTrophyGroup::fromArray($group, $usesPlayStation5Assets),
                $this->gameService->getTrophyGroups($this->game->getNpCommunicationId())
            );
        }

        return $this->trophyGroups;
    }

    public function getTrophyGroupPlayer(string $groupId): ?GameTrophyGroupPlayer
    {
        if ($this->playerAccountId === null) {
            return null;
        }

        if (!array_key_exists($groupId, $this->trophyGroupPlayers)) {
            $this->trophyGroupPlayers[$groupId] = $this->gameService->getTrophyGroupPlayer(
                $this->game->getNpCommunicationId(),
                $groupId,
                $this->playerAccountId
            );
        }

        return $this->trophyGroupPlayers[$groupId];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTrophies(string $groupId): array
    {
        if (!array_key_exists($groupId, $this->trophiesByGroup)) {
            $this->trophiesByGroup[$groupId] = $this->gameService->getTrophies(
                $this->game->getNpCommunicationId(),
                $groupId,
                $this->playerAccountId,
                $this->sort
            );
        }

        return $this->trophiesByGroup[$groupId];
    }

    /**
     * @return GameTrophyRow[]
     */
    public function getTrophyRows(string $groupId): array
    {
        $usesPlayStation5Assets = $this->usesPlayStation5Assets();

        return array_map(
            fn (array $trophy): GameTrophyRow => GameTrophyRow::fromArray(
                $trophy,
                $this->utility,
                $usesPlayStation5Assets
            ),
            $this->getTrophies($groupId)
        );
    }

    #[\NoDiscard]
    public function createMetaData(): PageMetaData
    {
        return (new PageMetaData())
            ->withTitle($this->game->getName() . ' Trophies')
            ->withDescription(
                $this->game->getBronze() . ' Bronze ~ '
                . $this->game->getSilver() . ' Silver ~ '
                . $this->game->getGold() . ' Gold ~ '
                . $this->game->getPlatinum() . ' Platinum'
            )
            ->withImage('/img/title/' . $this->game->getIconUrl())
            ->withUrl('/game/' . $this->game->getId() . '-' . $this->getGameSlug());
    }

    public function getPageTitle(): string
    {
        return $this->game->getName() . ' Trophies ~ PSN 100%';
    }

    public function getGameSlug(): string
    {
        return $this->utility->slugify($this->game->getName());
    }

    private function usesPlayStation5Assets(): bool
    {
        return Platform::usesPlayStation5Assets($this->game->getPlatform());
    }
}
