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
            self::MergeAgain => 'The merged game has the new trophies already, from another version.',
            self::Copy => 'Every version has new trophies. Copy one of them, and merge the others again.',
            self::Rescan => 'Another version has changed since this one was compared with Sony.',
            self::Compare => 'It isn\'t certain that the new trophies are the missing ones. Merge the version again if '
                . 'they are, or merge them as single trophies. Split the game if they are others.',
            self::Split => 'Sony hasn\'t given this version the same trophies. Delete the merged game if it only has '
                . 'two versions. Otherwise reset it, and merge those that are the same again. Then make the version '
                . 'with fewer trophies obsolete, with the other one as its replacement.',
            self::CloneAgain => 'No version has these trophies. Delete the merged game, and clone one of its versions.',
        };
    }
}
