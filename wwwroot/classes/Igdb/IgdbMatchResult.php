<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Outcome of an automatic IGDB match attempt for a trophy list.
 */
enum IgdbMatchResult: int
{
    /** Exactly one IGDB game fit and was linked. */
    case Linked = 1;

    /** No IGDB game with the same name on the list's platforms. */
    case NoMatch = 2;

    /** More than one IGDB game fit, so an admin or visitor has to choose. */
    case Ambiguous = 3;

    /** The only fitting game was ruled out for this list by an admin. */
    case Rejected = 4;
}
