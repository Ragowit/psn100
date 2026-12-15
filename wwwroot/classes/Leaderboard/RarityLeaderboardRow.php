<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PSN100\PlayerLeaderboardFilter;
use PSN100\Utility;

final readonly class RarityLeaderboardRow extends AbstractLeaderboardRow
{
    /**
     * @param array<string, mixed> $player
     * @param array<string, int|string> $filterParameters
     */
    public function __construct(
        array $player,
        PlayerLeaderboardFilter $filter,
        Utility $utility,
        ?string $highlightedPlayerId,
        array $filterParameters
    ) {
        parent::__construct(
            $player,
            $filter,
            $utility,
            $highlightedPlayerId,
            $filterParameters,
            'ranking',
            'rarity_rank_last_week',
            'ranking_country',
            'rarity_rank_country_last_week'
        );
    }

    public function getLegendaryCount(): int
    {
        return $this->getInt('legendary');
    }

    public function getEpicCount(): int
    {
        return $this->getInt('epic');
    }

    public function getRareCount(): int
    {
        return $this->getInt('rare');
    }

    public function getUncommonCount(): int
    {
        return $this->getInt('uncommon');
    }

    public function getCommonCount(): int
    {
        return $this->getInt('common');
    }

    public function getRarityPoints(): int
    {
        return $this->getInt('rarity_points');
    }
}
