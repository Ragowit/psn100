<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\PlayerTrophy;
use PSN100\TrophyProgress;

/**
 * A trophy group and its trophies, with what the player whose trophies the page shows has earned of them.
 */
final readonly class PlayerTrophyGroup
{
    /**
     * @param ?TrophyProgress $progress null when no player is shown, or one who hasn't played the game
     * @param list<PlayerTrophy> $trophies
     */
    public function __construct(
        public GameTrophyGroup $group,
        public ?TrophyProgress $progress,
        public array $trophies,
    ) {
    }
}
