<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * The player that the admin is asked about before anything is deleted.
 */
final readonly class DeletePlayerConfirmation
{
    public function __construct(public string $accountId, public string $onlineId)
    {
    }
}
