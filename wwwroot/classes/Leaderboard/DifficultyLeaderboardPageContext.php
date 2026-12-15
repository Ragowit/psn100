<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PDO;
use PlayerDifficultyLeaderboardService;
use PlayerLeaderboardDataProvider;
use PlayerLeaderboardFilter;
use Utility;

require_once __DIR__ . '/../PlayerDifficultyLeaderboardService.php';

final class DifficultyLeaderboardPageContext extends AbstractLeaderboardPageContext
{
    private const string TITLE = 'PSN Difficulty Leaderboard ~ PSN 100%';

    #[\Override]
    public function getTitle(): string
    {
        return self::TITLE;
    }

    #[\Override]
    protected static function createDataProvider(PDO $database): PlayerLeaderboardDataProvider
    {
        return new PlayerDifficultyLeaderboardService($database);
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
        return new DifficultyLeaderboardRow(
            $player,
            $filter,
            $utility,
            $highlightedPlayerId,
            $filterParameters
        );
    }
}
