<?php

declare(strict_types=1);

namespace PSN100\Cron;

/**
 * The player whose turn it is.
 */
final readonly class PlayerToScan
{
    /**
     * @param string|null $accountId Null when nobody here has the name. It is a new player then, or a new name.
     */
    public function __construct(public string $onlineId, public ?string $accountId = null)
    {
    }
}
