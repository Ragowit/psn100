<?php

declare(strict_types=1);

namespace PSN100;

/**
 * How far a player has come in the games that count.
 */
final readonly class PlayerSummary
{
    /**
     * @param float $averageProgress in percent
     */
    public function __construct(
        public int $games = 0,
        public int $completedGames = 0,
        public float $averageProgress = 0.0,
        public int $unearnedTrophies = 0,
    ) {
    }
}
