<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum IgdbSubmissionAdminAction: string
{
    /** Link the list to the proposed game. */
    case Accept = 'accept';

    /** Turn down the proposed game and remember it as rejected. */
    case Reject = 'reject';

    /** Remove the current link ("no IGDB game fits"). */
    case Unlink = 'unlink';

    /** Keep the current link and clear all submissions for the list. */
    case Dismiss = 'dismiss';

    /** Clear submissions whose IGDB game couldn't be found. */
    case DiscardNotFound = 'discard-not-found';
}
