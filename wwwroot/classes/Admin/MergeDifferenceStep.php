<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * What to do next about a merged game whose versions don't have the same trophies, or about one of the versions.
 */
enum MergeDifferenceStep
{
    case MergeAgain;
    case Copy;
    case Rescan;
    case Compare;
    case Split;
    case CloneAgain;

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::MergeAgain => 'Merge again',
            self::Copy => 'Copy',
            self::Rescan => 'Rescan',
            self::Compare => 'Compare',
            self::Split => 'Split',
            self::CloneAgain => 'Clone again',
        };
    }

    #[\NoDiscard]
    public function explanation(): string
    {
        return match ($this) {
            self::MergeAgain => 'The version has the missing trophies, but they aren\'t merged yet.',
            self::Copy => 'Every version has new trophies. Copy one of them, and merge the others again.',
            self::Rescan => 'Another version has changed since this one was compared with Sony.',
            self::Compare => 'The missing trophies may be the new ones, or among those that are merged into one. Merge '
                . 'the version again if they are, or merge them as single trophies. Split the game if they are others.',
            self::Split => 'Sony hasn\'t given the versions the same trophies. Take this one out of the merged game. '
                . 'The list with fewer trophies becomes obsolete, and the other one replaces it.',
            self::CloneAgain => 'No version has these trophies, or the merged game has them twice. Delete the merged '
                . 'game, clone one of its versions, and merge all of them into the clone.',
        };
    }
}
