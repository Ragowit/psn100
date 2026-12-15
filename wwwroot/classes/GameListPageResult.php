<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameListPageResult
{
    /**
     * @param list<GameListItem> $games
     */
    public function __construct(
        final public array $games,
        final public int $totalGames,
    ) {
    }
}
