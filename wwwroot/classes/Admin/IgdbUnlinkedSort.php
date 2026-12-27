<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * Order of the "not linked" list on the IGDB status page. Trophy list ids grow as lists are
 * added, so the id is the order they were added in (as the "Added" sort on /game).
 */
enum IgdbUnlinkedSort: string
{
    case Newest = 'newest';
    case Oldest = 'oldest';

    #[\NoDiscard]
    public static function fromQuery(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Newest) : self::Newest;
    }

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::Newest => 'Newest first',
            self::Oldest => 'Oldest first',
        };
    }
}
