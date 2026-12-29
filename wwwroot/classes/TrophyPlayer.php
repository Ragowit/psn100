<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The player whose trophy a trophy's page shows.
 */
final readonly class TrophyPlayer
{
    public function __construct(
        public string $accountId,
        public string $onlineId,
        public PlayerTrophy $trophy,
    ) {
    }
}
