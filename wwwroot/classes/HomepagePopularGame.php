<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\Game;

final readonly class HomepagePopularGame
{
    public function __construct(
        public Game $game,
        public int $recentPlayers,
    ) {
    }
}
