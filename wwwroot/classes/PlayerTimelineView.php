<?php

declare(strict_types=1);

namespace PSN100;

/**
 * What a bar in a player's timeline stands for: a whole game, or one of its trophy groups
 * (the base game and each add-on).
 */
enum PlayerTimelineView: string
{
    case Games = 'games';
    case Groups = 'groups';

    public function getLabel(): string
    {
        return match ($this) {
            self::Games => 'Games',
            self::Groups => 'Trophy groups',
        };
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\NoDiscard]
    public static function fromQuery(array $query): self
    {
        return self::tryFrom(RequestParameter::toText($query['show'] ?? null) |> strtolower(...)) ?? self::Games;
    }

    /**
     * What a link to the view needs. The default view is left out, so it has only one address.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function getQuery(): array
    {
        return $this === self::Games ? [] : ['show' => $this->value];
    }
}
