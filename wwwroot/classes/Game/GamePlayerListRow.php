<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\ListedPlayer;
use PSN100\TrophyProgress;

/**
 * A player in a list of a game's players.
 */
final readonly class GamePlayerListRow
{
    /**
     * @param string $date when the player completed the game, or was last active in it
     * @param ?string $completionTime from the first trophy to the last, in the list of the fastest players
     */
    public function __construct(
        public ListedPlayer $player,
        public TrophyProgress $progress,
        public string $date,
        public ?string $completionTime = null,
    ) {
    }
}
