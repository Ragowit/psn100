<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\Game;

/**
 * A game that a player has played.
 */
final readonly class PlayerGame
{
    /**
     * What fromRow() reads, from trophy_title tt, trophy_title_meta ttm and trophy_title_player ttp. The points
     * that the player has are in rarity_points and in_game_rarity_points.
     */
    public const string COLUMNS = Game::COLUMNS . ', tt.bronze AS max_bronze, tt.silver AS max_silver,'
        . ' tt.gold AS max_gold, tt.platinum AS max_platinum, ttm.rarity_points AS max_rarity_points,'
        . ' ttm.in_game_rarity_points AS max_in_game_rarity_points, ttp.bronze, ttp.silver, ttp.gold, ttp.platinum,'
        . ' ttp.progress, ttp.last_updated_date';

    public function __construct(
        public Game $game,
        public TrophyProgress $progress,
        public TrophyCounts $maxTrophies,
        public int $rarityPoints,
        public int $maxRarityPoints,
        public int $inGameRarityPoints,
        public int $maxInGameRarityPoints,
        public string $lastUpdatedDate,
        public ?string $completionLabel = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row, ?string $completionLabel): self
    {
        return new self(
            Game::fromRow($row),
            TrophyProgress::fromRow($row),
            TrophyCounts::fromRow($row, 'max_'),
            (int) ($row['rarity_points'] ?? 0),
            (int) $row['max_rarity_points'],
            (int) ($row['in_game_rarity_points'] ?? 0),
            (int) $row['max_in_game_rarity_points'],
            (string) $row['last_updated_date'],
            $completionLabel,
        );
    }

    /**
     * What the player has and can have of each kind of points.
     *
     * @return array<string, array{int, int}>
     */
    public function getPoints(): array
    {
        return [
            'Trophy' => [
                PlayStationTrophyLevelCalculator::calculateTrophyPoints($this->progress->trophies),
                PlayStationTrophyLevelCalculator::calculateTrophyPoints($this->maxTrophies),
            ],
            'Rarity' => [$this->rarityPoints, $this->maxRarityPoints],
            'Difficulty' => [$this->inGameRarityPoints, $this->maxInGameRarityPoints],
        ];
    }
}
