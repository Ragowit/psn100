<?php

declare(strict_types=1);

namespace PSN100\Cron;

use Closure;
use DateInterval;
use DateTimeImmutable;
use PSN100\Igdb\IgdbAutoMatcher;
use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSubmissionResolver;
use PSN100\Igdb\IgdbSyncService;
use PSN100\Psn100Logger;
use Throwable;

/**
 * Keeps the IGDB data on the game pages current.
 *
 * Every run links unlinked trophy lists that have a safe IGDB match, fetches
 * games that were linked since the last run and looks up the IGDB games
 * visitors suggested. Once a day it
 * refetches linked games that changed on IGDB, and once a week it refetches
 * every linked game (company renames and similar edits don't always touch the
 * game's own updated_at) and drops games nothing links to any more. Last, it
 * counts the genres, themes and so on that the filter on /game lists.
 *
 * Like the other cron jobs it retries failed steps until they succeed, with a
 * growing pause so an IGDB outage doesn't hammer the API.
 */
final readonly class IgdbSyncCronJob implements CronJobInterface
{
    private const string CHANGED_SYNC_INTERVAL = 'P1D';
    private const string FULL_SYNC_INTERVAL = 'P7D';

    /** Look this far back past the last changed sync, in case IGDB's clock or ours drifts. */
    private const string CHANGED_SYNC_OVERLAP = 'PT1H';

    private const int INITIAL_RETRY_DELAY_SECONDS = 60;
    private const int MAX_RETRY_DELAY_SECONDS = 1800;

    /** @var Closure(int): void */
    private Closure $sleeper;

    /** @var Closure(): DateTimeImmutable */
    private Closure $clock;

    /**
     * @param (Closure(int): void)|null $sleeper
     * @param (Closure(): DateTimeImmutable)|null $clock
     */
    public function __construct(
        private IgdbSyncService $syncService,
        private IgdbStateRepository $state,
        private ?Psn100Logger $logger = null,
        ?Closure $sleeper = null,
        ?Closure $clock = null,
        private ?IgdbSubmissionResolver $submissionResolver = null,
        private ?IgdbAutoMatcher $autoMatcher = null,
        private ?IgdbFilterOptionRepository $filterOptions = null,
    ) {
        $this->sleeper = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
        $this->clock = $clock ?? static fn(): DateTimeImmutable => new DateTimeImmutable('now');
    }

    public function run(): void
    {
        if ($this->autoMatcher !== null) {
            $matcher = $this->autoMatcher;
            $this->executeWithRetry('automatic matches', fn(): int => $matcher->matchDue());
        }

        $this->executeWithRetry('new links', fn(): int => $this->syncService->syncUnfetched());

        if ($this->submissionResolver !== null) {
            $resolver = $this->submissionResolver;
            $this->executeWithRetry('visitor submissions', fn(): int => $resolver->resolvePending());
        }

        $this->refreshLinkedGames();

        if ($this->filterOptions !== null) {
            $filterOptions = $this->filterOptions;
            $this->executeWithRetry('filter options', fn(): int => $filterOptions->refreshListedOptions());
        }
    }

    private function refreshLinkedGames(): void
    {
        $now = ($this->clock)();
        $lastFull = $this->state->getTime(IgdbStateRepository::LAST_FULL_SYNC);
        if ($lastFull === null || $lastFull->add(new DateInterval(self::FULL_SYNC_INTERVAL)) <= $now) {
            $this->executeWithRetry('full refresh', fn(): int => $this->syncService->syncAll());
            $this->state->setTime(IgdbStateRepository::LAST_FULL_SYNC, $now);
            $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, $now);

            return;
        }

        $lastChanged = $this->state->getTime(IgdbStateRepository::LAST_CHANGED_SYNC) ?? $lastFull;
        if ($lastChanged->add(new DateInterval(self::CHANGED_SYNC_INTERVAL)) <= $now) {
            $since = $lastChanged->sub(new DateInterval(self::CHANGED_SYNC_OVERLAP));
            $this->executeWithRetry('changed games', fn(): int => $this->syncService->syncChanged($since));
            $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, $now);
        }
    }

    /**
     * @param Closure(): int $operation
     */
    private function executeWithRetry(string $step, Closure $operation): void
    {
        $delay = self::INITIAL_RETRY_DELAY_SECONDS;

        while (true) {
            try {
                $operation();

                return;
            } catch (Throwable $exception) {
                $this->logger?->log(sprintf(
                    'IGDB sync (%s) failed, retrying in %d s: %s',
                    $step,
                    $delay,
                    $exception->getMessage()
                ));
                ($this->sleeper)($delay);
                $delay = min($delay * 2, self::MAX_RETRY_DELAY_SECONDS);
            }
        }
    }
}
