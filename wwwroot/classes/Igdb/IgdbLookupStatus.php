<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Whether the IGDB game a visitor named has been looked up (igdb_submission.lookup_status).
 */
enum IgdbLookupStatus: int
{
    case Pending = 0;
    case Found = 1;
    case NotFound = 2;
    /** Nothing to look up: a wrong-link report without a proposed game. */
    case NotNeeded = 3;
}
