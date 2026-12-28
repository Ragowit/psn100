<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use Generator;

/**
 * A player whose trophies are read.
 */
final readonly class TrophyUser
{
    public function __construct(
        private PsnTrophyClient $client,
        private string $accountId,
        private string $onlineId = '',
    ) {
    }

    public function accountId(): string
    {
        return $this->accountId;
    }

    public function onlineId(): string
    {
        return $this->onlineId;
    }

    public function trophySummary(): TrophySummary
    {
        return $this->client->trophySummary($this->accountId);
    }

    /**
     * @return Generator<int, UserTrophyTitle>
     */
    public function trophyTitles(): Generator
    {
        return $this->client->trophyTitles($this->accountId);
    }
}
