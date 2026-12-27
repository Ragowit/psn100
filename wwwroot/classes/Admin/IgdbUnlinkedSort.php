<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * Order of the "not linked" list on the IGDB status page. Trophy list ids grow as lists are
 * added, so the id is the order they were added in (as the "Added" sort on /game).
 * "Most owners" puts the lists most players have first.
 */
enum IgdbUnlinkedSort: string
{
    case Newest = 'newest';
    case Oldest = 'oldest';
    case MostOwners = 'owners';

    #[\NoDiscard]
    public static function fromQuery(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Newest) : self::Newest;
    }

    #[\NoDiscard]
    public function orderBy(): string
    {
        return match ($this) {
            self::Newest => 'tt.id DESC',
            self::Oldest => 'tt.id ASC',
            self::MostOwners => 'ttm.owners DESC, tt.id DESC',
        };
    }

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::Newest => 'Newest first',
            self::Oldest => 'Oldest first',
            self::MostOwners => 'Most owners first',
        };
    }
}
