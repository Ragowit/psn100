<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PDO;
use PSN100\PlayerLeaderboardDataProvider;
use PSN100\PlayerLeaderboardFilter;
use PSN100\PlayerLeaderboardService;
use PSN100\Utility;

final class TrophyLeaderboardPageContext extends AbstractLeaderboardPageContext
{
    private const string TITLE = 'PSN Trophy Leaderboard ~ PSN 100%';

    #[\Override]
    public function getTitle(): string
    {
        return self::TITLE;
    }

    #[\Override]
    protected static function createDataProvider(PDO $database): PlayerLeaderboardDataProvider
    {
        return new PlayerLeaderboardService($database);
    }

    /**
     * @param array<string, mixed> $player
     * @param array<string, string> $filterParameters
     */
    #[\Override]
    protected function createRow(
        array $player,
        PlayerLeaderboardFilter $filter,
        Utility $utility,
        ?string $highlightedPlayerId,
        array $filterParameters
    ): AbstractLeaderboardRow {
        return new TrophyLeaderboardRow(
            $player,
            $filter,
            $utility,
            $highlightedPlayerId,
            $filterParameters
        );
    }
}
