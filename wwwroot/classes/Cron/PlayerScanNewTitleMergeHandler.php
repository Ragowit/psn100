<?php

declare(strict_types=1);

namespace PSN100\Cron;

/**
 * Triggers automatic trophy-title merges when a new title appears during player scans.
 */
interface PlayerScanNewTitleMergeHandler
{
    public function handleNewTitle(string $npCommunicationId): void;
}
