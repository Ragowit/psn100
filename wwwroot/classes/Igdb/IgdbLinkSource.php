<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Who linked a trophy list to an IGDB game (igdb_link.source).
 */
enum IgdbLinkSource: int
{
    case Admin = 1;
    case Automatic = 2;
    case Suggestion = 3;

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Automatic => 'Automatic match',
            self::Suggestion => 'Visitor suggestion',
        };
    }
}
