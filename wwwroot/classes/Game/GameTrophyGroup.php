<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\Image\PsnImageType;
use PSN100\TrophyCounts;
use PSN100\TrophyGroupId;

/**
 * The base game, or a DLC, of a game.
 */
final readonly class GameTrophyGroup
{
    /**
     * What fromRow() reads, from trophy_group tg.
     */
    public const string COLUMNS = 'tg.group_id, tg.name AS group_name, tg.detail AS group_detail,'
        . ' tg.icon_url AS group_icon_url, tg.bronze, tg.silver, tg.gold, tg.platinum';

    public function __construct(
        public Game $game,
        public string $id,
        public string $name,
        public string $detail = '',
        public string $iconUrl = PsnImageType::NO_FILE,
        public TrophyCounts $trophies = new TrophyCounts(),
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row, Game $game): self
    {
        return new self(
            $game,
            (string) $row['group_id'],
            (string) $row['group_name'],
            (string) $row['group_detail'],
            (string) $row['group_icon_url'],
            TrophyCounts::fromRow($row),
        );
    }

    #[\NoDiscard]
    public function getPath(): string
    {
        return $this->game->getPath() . '#' . rawurlencode($this->id);
    }

    #[\NoDiscard]
    public function getIconPath(): string
    {
        return PsnImageType::Group->getPath($this->iconUrl, $this->game->platform);
    }

    public function isBaseGame(): bool
    {
        return $this->id === TrophyGroupId::Default->value;
    }
}
