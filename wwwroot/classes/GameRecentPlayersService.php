<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\GameDetails;

final readonly class GameRecentPlayersService
{
    public const int RECENT_PLAYERS_LIMIT = 10;

    public function __construct(private PDO $database)
    {
    }

    public function getGame(int $gameId): ?GameDetails
    {
        return new GameService($this->database)->getGame($gameId);
    }

    public function getPlayerAccountId(string $onlineId): ?string
    {
        return (new GamePlayerProgressService($this->database))->getPlayerAccountId($onlineId);
    }

    public function getGamePlayer(string $npCommunicationId, string $accountId): ?TrophyProgress
    {
        return (new GamePlayerProgressService($this->database))->getGamePlayer($npCommunicationId, $accountId);
    }

    /**
     * @return GameRecentPlayer[]
     */
    public function getRecentPlayers(
        string $npCommunicationId,
        PlayerListFilter $filter,
        GameRecentPlayersView $view = GameRecentPlayersView::All,
    ): array {
        $queryBuilder = new GameRecentPlayersQueryBuilder($filter, self::RECENT_PLAYERS_LIMIT, $view);
        $query = $queryBuilder->prepare($this->database, $npCommunicationId);
        $query->execute();

        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        return array_map(GameRecentPlayer::fromArray(...), $rows);
    }
}
