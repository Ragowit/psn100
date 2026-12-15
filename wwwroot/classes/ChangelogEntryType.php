<?php

declare(strict_types=1);

require_once __DIR__ . '/CommaSeparatedValues.php';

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
}
