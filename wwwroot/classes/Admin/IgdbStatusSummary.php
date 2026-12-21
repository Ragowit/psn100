<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;

/**
 * Counts and times shown at the top of the IGDB status page. Times are UTC.
 */
final readonly class IgdbStatusSummary
{
    /**
     * @param array<int, int> $linksBySource IgdbLinkSource value => trophy lists
     * @param array<int, int> $attemptsByResult IgdbMatchResult value => trophy lists, latest attempt per list
     * @param array<int, int> $recentAttemptsByResult IgdbMatchResult value => attempts in the last 24 hours
     */
    public function __construct(
        public ?DateTimeImmutable $lastRunFinishedAt,
        public ?DateTimeImmutable $lastFullRefreshAt,
        public ?DateTimeImmutable $lastChangedRefreshAt,
        public ?DateTimeImmutable $lastFailureAt,
        public ?string $lastFailureMessage,
        public int $trophyLists,
        public array $linksBySource,
        public int $missingOnIgdb,
        public int $igdbGames,
        public int $igdbGamesWithStoreLink,
        public array $attemptsByResult,
        public array $recentAttemptsByResult,
        public int $neverTried,
        public int $dueForRetry,
        public int $waitingForRetry,
        public int $withOpenSubmission,
        public int $openSubmissionLists,
    ) {
    }

    public function linkedLists(): int
    {
        return array_sum($this->linksBySource);
    }

    public function unlinkedLists(): int
    {
        return max(0, $this->trophyLists - $this->linkedLists());
    }

    /**
     * Lists the automatic matcher will try next: never tried plus due for a retry.
     */
    public function matchQueue(): int
    {
        return $this->neverTried + $this->dueForRetry;
    }
}
