<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

enum CheatRuleMode: string
{
    /** Matches are only listed for manual review. */
    case REVIEW = 'review';

    /** Matches are trusted enough to flag the player automatically. */
    case AUTO = 'auto';
}
