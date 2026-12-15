<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

enum CheatRuleType: string
{
    /** A trophy the community considers bugged or impossible, optionally within a date window. */
    case UNOBTAINABLE = 'unobtainable';

    /** Two trophies whose signed (or absolute) time difference falls inside a suspicious range. */
    case PAIR_TIMING = 'pair_timing';

    /** Too many other trophies in the same game earned at or after a marker trophy. */
    case AFTER_MARKER = 'after_marker';
}
