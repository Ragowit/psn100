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

    #[\NoDiscard]
    public static function fromMixed(mixed $value): self
    {
        if (!is_string($value)) {
            return self::Games;
        }

        return self::tryFrom($value |> trim(...) |> strtolower(...)) ?? self::Games;
    }

    /**
     * The default view is left out, so it has only one address.
     *
     * @return array<string, string>
     */
    public function toQueryParameters(): array
    {
        return $this === self::Games ? [] : ['show' => $this->value];
    }
}
