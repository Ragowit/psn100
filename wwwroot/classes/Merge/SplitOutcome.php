<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * Which list is obsolete after a version has been taken out of a merged game, because its trophies are different.
 */
enum SplitOutcome: string
{
    case VersionIsObsolete = 'version';
    case OthersAreObsolete = 'others';
    case BothCount = 'none';

    #[\NoDiscard]
    public function label(): string
    {
        return match ($this) {
            self::VersionIsObsolete => 'The version',
            self::OthersAreObsolete => 'The others',
            self::BothCount => 'None of them',
        };
    }
}
