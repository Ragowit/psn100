<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PDO;
use PlayerLeaderboardDataProvider;
use PlayerLeaderboardFilter;
use PlayerLeaderboardService;
use Utility;

require_once __DIR__ . '/../PlayerLeaderboardService.php';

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
