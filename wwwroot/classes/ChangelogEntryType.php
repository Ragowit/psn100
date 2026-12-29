<?php

declare(strict_types=1);

namespace PSN100;

enum ChangelogEntryType: string
{
    case GAME_CLONE = 'GAME_CLONE';
    case GAME_COPY = 'GAME_COPY';
    case GAME_DELETE = 'GAME_DELETE';
    case GAME_DELISTED = 'GAME_DELISTED';
    case GAME_DELISTED_AND_OBSOLETE = 'GAME_DELISTED_AND_OBSOLETE';
    case GAME_HISTORY_SNAPSHOT = 'GAME_HISTORY_SNAPSHOT';
    case GAME_MERGE = 'GAME_MERGE';
    case GAME_NORMAL = 'GAME_NORMAL';
    case GAME_OBSOLETE = 'GAME_OBSOLETE';
    case GAME_OBTAINABLE = 'GAME_OBTAINABLE';
    case GAME_RESCAN = 'GAME_RESCAN';
    case GAME_RESET = 'GAME_RESET';
    case GAME_UNOBTAINABLE = 'GAME_UNOBTAINABLE';
    case GAME_UPDATE = 'GAME_UPDATE';
    case GAME_VERSION = 'GAME_VERSION';
    case UNKNOWN = 'UNKNOWN';

    /**
     * Whether the changelog shows the changes of this type. Rescans and new versions are too many and say too
     * little; the page of the game tells when it was last updated.
     */
    public function isListed(): bool
    {
        return match ($this) {
            self::GAME_RESCAN,
            self::GAME_VERSION,
            self::UNKNOWN => false,
            self::GAME_CLONE,
            self::GAME_COPY,
            self::GAME_DELETE,
            self::GAME_DELISTED,
            self::GAME_DELISTED_AND_OBSOLETE,
            self::GAME_HISTORY_SNAPSHOT,
            self::GAME_MERGE,
            self::GAME_NORMAL,
            self::GAME_OBSOLETE,
            self::GAME_OBTAINABLE,
            self::GAME_RESET,
            self::GAME_UNOBTAINABLE,
            self::GAME_UPDATE => true,
        };
    }
}
