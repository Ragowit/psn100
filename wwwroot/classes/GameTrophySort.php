<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\GamePlayer;

/**
 * The order of the trophies on a game's page.
 */
enum GameTrophySort: string
{
    case Default = 'default';
    case Date = 'date';
    case Rarity = 'rarity';

    /**
     * The orders to choose between. Without a player there are no dates.
     *
     * @return non-empty-list<self>
     */
    public static function forPlayer(?GamePlayer $player): array
    {
        return $player === null ? [self::Default, self::Rarity] : self::cases();
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\NoDiscard]
    public static function fromQuery(array $query, ?GamePlayer $player): self
    {
        return array_find(
            self::forPlayer($player),
            static fn (self $sort): bool => $sort->value === ($query['sort'] ?? null)
        ) ?? self::Default;
    }
}
