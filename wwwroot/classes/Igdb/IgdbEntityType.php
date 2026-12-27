<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * IGDB endpoints whose rows we keep in igdb_entity (id + name).
 */
enum IgdbEntityType: int
{
    case Genre = 1;
    case Theme = 2;
    case GameMode = 3;
    case PlayerPerspective = 4;
    case Company = 5;
    case Collection = 6;
    case Franchise = 7;
    case AgeRatingCategory = 8;
    case Language = 9;
}
