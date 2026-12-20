<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * What a visitor sent in about a trophy list's IGDB link (igdb_submission.kind).
 */
enum IgdbSubmissionKind: int
{
    /** The list has no IGDB link; the visitor proposes one. */
    case Suggestion = 1;

    /** The list's IGDB link is wrong; the visitor may name the right game. */
    case WrongLink = 2;

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::Suggestion => 'Suggestion',
            self::WrongLink => 'Wrong link report',
        };
    }
}
