<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * Kinds of work on the admin pages that wait for a person to act.
 */
enum AdminPendingTask
{
    case CheatReview;
    case IgdbSuggestion;
    case LogEntry;
    case MergeDifference;
    case PlayerReport;
    case PsnpPlusDifference;
}
