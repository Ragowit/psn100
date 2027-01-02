<?php

declare(strict_types=1);

namespace PSN100\Cron;

use Closure;
use DateInterval;
use DateTimeImmutable;
use PDO;
use PSN100\Igdb\IgdbAutoMatcher;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbGameFetcher;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbLinkManager;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbMatchRepository;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\Igdb\IgdbSubmissionResolver;
use PSN100\Igdb\IgdbSyncService;
use PSN100\Psn100Logger;

/**
 * Keeps the IGDB data on the game pages current.
 *
 * Every run links unlinked trophy lists that have a safe IGDB match, fetches
 * games that were linked since the last run and looks up the IGDB games
 * visitors suggested. Once a day it refetches linked games that changed on
 * IGDB, and once a week it refetches every linked game (company renames and
 * similar edits don't always touch the game's own updated_at) and drops games
 * nothing links to any more. Last, it counts the genres, themes and so on that
 * the filter on /game lists.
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

    private const int FIRST_PAUSE_SECONDS = 60;
    private const int LONGEST_PAUSE_SECONDS = 1800;

    private CronJobSteps $steps;

    private IgdbStateRepository $state;

    private IgdbAutoMatcher $autoMatcher;

    private IgdbSyncService $syncService;

    private IgdbSubmissionResolver $submissionResolver;

    private IgdbFilterOptionRepository $filterOptions;

    /** @var Closure(): DateTimeImmutable */
    private Closure $clock;

    /**
     * @param Closure(int): mixed $sleeper
     * @param (Closure(): DateTimeImmutable)|null $clock
     */
    public function __construct(
        PDO $database,
        IgdbClient $client,
        Closure $sleeper = sleep(...),
        ?Closure $clock = null,
    ) {
        $logger = new Psn100Logger($database);
        $links = new IgdbLinkRepository($database);
        $this->steps = new CronJobSteps(
            'IGDB sync',
            $logger,
            $sleeper,
            self::FIRST_PAUSE_SECONDS,
            self::LONGEST_PAUSE_SECONDS
        );
        $this->state = new IgdbStateRepository($database);
        $this->autoMatcher = new IgdbAutoMatcher(
            $client,
            new IgdbMatchRepository($database),
            IgdbLinkManager::create($database),
            new IgdbRejectionRepository($database),
            $logger
        );
        $this->syncService = new IgdbSyncService(
            new IgdbGameFetcher($client),
            new IgdbGameRepository($database),
            $links,
            $logger
        );
        $this->submissionResolver = new IgdbSubmissionResolver($client, new IgdbSubmissionRepository($database));
        $this->filterOptions = new IgdbFilterOptionRepository($database, $this->state);
        $this->clock = $clock ?? static fn(): DateTimeImmutable => new DateTimeImmutable('now');
    }

    #[\Override]
    public function run(): void
    {
        $this->steps->run('automatic matches', fn(): int => $this->autoMatcher->matchDue());
        $this->steps->run('new links', fn(): int => $this->syncService->syncUnfetched());
        $this->steps->run('visitor submissions', fn(): int => $this->submissionResolver->resolvePending());
        $this->refreshLinkedGames();
        $this->steps->run('filter options', fn(): int => $this->filterOptions->refreshListedOptions());
    }

    private function refreshLinkedGames(): void
    {
        $now = ($this->clock)();
        $lastFull = $this->state->getTime(IgdbStateRepository::LAST_FULL_SYNC);
        if ($lastFull === null || $lastFull->add(new DateInterval(self::FULL_SYNC_INTERVAL)) <= $now) {
            $this->steps->run('full refresh', fn(): int => $this->syncService->syncAll());
            $this->state->setTime(IgdbStateRepository::LAST_FULL_SYNC, $now);
            $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, $now);

            return;
        }

        $lastChanged = $this->state->getTime(IgdbStateRepository::LAST_CHANGED_SYNC) ?? $lastFull;
        if ($lastChanged->add(new DateInterval(self::CHANGED_SYNC_INTERVAL)) <= $now) {
            $since = $lastChanged->sub(new DateInterval(self::CHANGED_SYNC_OVERLAP));
            $this->steps->run('changed games', fn(): int => $this->syncService->syncChanged($since));
            $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, $now);
        }
    }
}
