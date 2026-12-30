<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\TrophyProgress;

/**
 * The player whose trophies the pages of a game show.
 */
final readonly class GamePlayer
{
    /**
     * @param ?TrophyProgress $progress what the player has earned of the game, or null when it isn't played
     */
    public function __construct(
        public string $accountId,
        public string $onlineId,
        public ?TrophyProgress $progress = null,
    ) {
    }
}
