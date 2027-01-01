<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Merge\VersionComparison;

/**
 * The two lists of merged games whose versions don't have the same trophies.
 */
enum MergeDifferenceTab: string
{
    /** A version has trophies that the merged game lacks. */
    case New = 'new';

    /** The merged game has trophies that a version lacks. */
    case Missing = 'missing';

    #[\NoDiscard]
    public static function fromQuery(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::New) : self::New;
    }

    /**
     * Every game is in one of the lists, also when it has both kinds of differences.
     */
    public function contains(VersionComparison $comparison): bool
    {
        return $comparison->hasNewTrophies() === ($this === self::New);
    }

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::New => 'New trophies',
            self::Missing => 'Missing trophies',
        };
    }

    #[\NoDiscard]
    public function description(): string
    {
        return match ($this) {
            self::New => 'Sony has given a version trophies that the merged game lacks, so nobody gets them there.',
            self::Missing => 'The merged game has trophies that a version lacks, so the players of that version can\'t '
                . 'complete it.',
        };
    }
}
