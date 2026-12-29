<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\Game;

/**
 * A game in the list of games.
 */
final readonly class GameListItem
{
    /**
     * What fromRow() reads, from trophy_title tt and trophy_title_meta ttm.
     */
    public const string COLUMNS = Game::COLUMNS . ', tt.bronze, tt.silver, tt.gold, tt.platinum, ttm.owners,'
        . ' ttm.difficulty, ttm.rarity_points, ttm.in_game_rarity_points';

    /**
     * @param bool $isCompleted by the player whose list it is
     * @param ?string $firstReleaseDate from IGDB, in a list that is sorted by it
     */
    public function __construct(
        public Game $game,
        public TrophyCounts $trophies = new TrophyCounts(),
        public int $owners = 0,
        public string $difficulty = '0',
        public int $rarityPoints = 0,
        public int $inGameRarityPoints = 0,
        public bool $isCompleted = false,
        public ?string $firstReleaseDate = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row can also have the player's progress, and first_release_date
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            Game::fromRow($row),
            TrophyCounts::fromRow($row),
            (int) $row['owners'],
            (string) $row['difficulty'],
            (int) $row['rarity_points'],
            (int) $row['in_game_rarity_points'],
            (int) ($row['progress'] ?? 0) === 100,
            isset($row['first_release_date']) ? (string) $row['first_release_date'] : null,
        );
    }
}
