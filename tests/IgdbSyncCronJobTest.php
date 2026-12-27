<?php

declare(strict_types=1);

use PSN100\Cron\IgdbSyncCronJob;
use PSN100\Igdb\IgdbAutoMatcher;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbGameFetcher;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbHttpResponse;
use PSN100\Igdb\IgdbHttpTransport;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbMatchRepository;
use PSN100\Igdb\IgdbReference;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSubmissionKind;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\Igdb\IgdbSubmissionResolver;
use PSN100\Igdb\IgdbSyncService;
use PSN100\Psn100Logger;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

/**
 * Records which kind of query the cron job sent; can fail the first N IGDB calls.
 */
final class IgdbSyncCronJobTestTransport implements IgdbHttpTransport
{
    /** @var list<string> */
    public array $bodies = [];

    public function __construct(private int $failuresLeft = 0)
    {
    }

    public function post(string $url, array $headers, string $body): IgdbHttpResponse
    {
        if (str_contains($url, 'twitch.tv')) {
            return new IgdbHttpResponse(200, '{"access_token":"t","expires_in":5000000}');
        }

        if ($this->failuresLeft > 0) {
            $this->failuresLeft--;

            return new IgdbHttpResponse(500, 'Internal Server Error');
        }

        $this->bodies[] = $body;

        return new IgdbHttpResponse(200, '[]');
    }
}

final class IgdbSyncCronJobTest extends TestCase
{
    private PDO $database;

    private IgdbStateRepository $state;

    /** @var list<int> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->database = IgdbTestDatabase::create();
        $this->state = new IgdbStateRepository($this->database);
        $this->sleeps = [];
        new IgdbLinkRepository($this->database)->save('NPWR00001_00', 1, IgdbLinkSource::Admin);
    }

    public function testFirstRunDoesFullRefresh(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00');
        $transport = new IgdbSyncCronJobTestTransport();

        $this->createJob($transport, $now)->run();

        $this->assertSame($now->getTimestamp(), $this->state->getTime(IgdbStateRepository::LAST_FULL_SYNC)?->getTimestamp());
        $this->assertSame($now->getTimestamp(), $this->state->getTime(IgdbStateRepository::LAST_CHANGED_SYNC)?->getTimestamp());
        $this->assertSame(0, $this->countChangedQueries($transport));
    }

    public function testRunsChangedSyncOnceADay(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00');
        $this->state->setTime(IgdbStateRepository::LAST_FULL_SYNC, $now->modify('-3 days'));
        $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, $now->modify('-2 hours'));

        $transport = new IgdbSyncCronJobTestTransport();
        $this->createJob($transport, $now)->run();
        $this->assertSame(0, $this->countChangedQueries($transport), 'No changed sync within a day.');

        $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, $now->modify('-25 hours'));
        $this->createJob($transport, $now)->run();
        $this->assertSame(
            5,
            $this->countChangedQueries($transport),
            'games, release_dates, involved_companies, external_games and language_supports'
                . ' (websites and age ratings have no updated_at).'
        );
        $this->assertStringContainsString(
            'updated_at > ' . $now->modify('-26 hours')->getTimestamp(),
            implode("\n", $transport->bodies),
            'Looks back one extra hour.'
        );
        $this->assertSame($now->getTimestamp(), $this->state->getTime(IgdbStateRepository::LAST_CHANGED_SYNC)?->getTimestamp());
    }

    public function testRetriesWithGrowingDelayUntilIgdbAnswers(): void
    {
        $transport = new IgdbSyncCronJobTestTransport(failuresLeft: 3);

        $this->createJob($transport, new DateTimeImmutable('2026-12-20 12:00:00'))->run();

        $this->assertSame([60, 120, 240], $this->sleeps);
        $this->assertSame('3', (string) $this->database->query("SELECT COUNT(*) FROM log WHERE message LIKE 'IGDB sync%'")->fetchColumn());
    }

    public function testLooksUpVisitorSubmissionsEveryRun(): void
    {
        $submissions = new IgdbSubmissionRepository($this->database);
        $submissions->create('NPWR00002_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(9), null, 'a');
        $transport = new IgdbSyncCronJobTestTransport();
        $client = new IgdbClient(new IgdbConfig('id', 'secret'), $transport, $this->state, static function (float $s): void {
        });
        $job = $this->createJob($transport, new DateTimeImmutable('2026-12-20 12:00:00'), new IgdbSubmissionResolver($client, $submissions));

        $job->run();

        $this->assertSame([], $submissions->findPendingLookups(10), 'The submission was looked up (IGDB returned nothing).');
    }

    public function testMatchesAutomaticallyBeforeFetchingNewLinks(): void
    {
        $this->database->exec('CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT, name TEXT, platform TEXT)');
        $this->database->exec('CREATE TABLE trophy_title_meta (np_communication_id TEXT, owners INTEGER, status INTEGER)');
        $this->database->exec("INSERT INTO trophy_title VALUES (2, 'NPWR00002_00', 'Some Game', 'PS4')");
        $this->database->exec("INSERT INTO trophy_title_meta VALUES ('NPWR00002_00', 0, 0)");
        $this->state->setTime(IgdbStateRepository::LAST_FULL_SYNC, new DateTimeImmutable('2026-12-19 12:00:00'));
        $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, new DateTimeImmutable('2026-12-20 11:00:00'));
        $transport = new IgdbSyncCronJobTestTransport();
        $client = new IgdbClient(new IgdbConfig('id', 'secret'), $transport, $this->state, static function (float $s): void {
        });
        $matcher = new IgdbAutoMatcher(
            $client,
            new IgdbMatchRepository($this->database),
            new IgdbLinkRepository($this->database),
            new IgdbRejectionRepository($this->database),
        );

        $this->createJob($transport, new DateTimeImmutable('2026-12-20 12:00:00'), matcher: $matcher)->run();

        $this->assertCount(2, $transport->bodies);
        $this->assertStringContainsString('search "Some Game";', $transport->bodies[0]);
        $this->assertStringContainsString('where id = (1)', $transport->bodies[1]);
    }

    public function testStoresFilterOptionsAfterBothKindsOfRun(): void
    {
        $this->database->exec('CREATE TABLE trophy_title_meta (np_communication_id TEXT, owners INTEGER, status INTEGER)');
        $filterOptions = new IgdbFilterOptionRepository($this->database, $this->state);
        $now = new DateTimeImmutable('2026-12-20 12:00:00');

        $this->createJob(new IgdbSyncCronJobTestTransport(), $now, filterOptions: $filterOptions)->run();
        $this->assertTrue($this->state->get('filter_options:genre') !== null, 'Stored after a full refresh.');

        $this->state->delete('filter_options:genre');
        $this->createJob(new IgdbSyncCronJobTestTransport(), $now->modify('+10 minutes'), filterOptions: $filterOptions)->run();
        $this->assertTrue($this->state->get('filter_options:genre') !== null, 'Stored after an ordinary run.');
    }

    public function testRetryLoopHasNoAttemptCap(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/IgdbSyncCronJob.php');

        $this->assertStringContainsString('while (true)', $source);
        $this->assertFalse(str_contains(strtolower($source), 'maxattempt'));
    }

    private function countChangedQueries(IgdbSyncCronJobTestTransport $transport): int
    {
        return count(array_filter($transport->bodies, static fn(string $b): bool => str_contains($b, 'updated_at >')));
    }

    private function createJob(
        IgdbSyncCronJobTestTransport $transport,
        DateTimeImmutable $now,
        ?IgdbSubmissionResolver $resolver = null,
        ?IgdbAutoMatcher $matcher = null,
        ?IgdbFilterOptionRepository $filterOptions = null
    ): IgdbSyncCronJob {
        $client = new IgdbClient(
            new IgdbConfig('id', 'secret'),
            $transport,
            $this->state,
            static function (float $seconds): void {
            },
        );
        $logger = new Psn100Logger($this->database);
        $service = new IgdbSyncService(
            new IgdbGameFetcher($client),
            new IgdbGameRepository($this->database),
            new IgdbLinkRepository($this->database),
            $logger,
        );

        return new IgdbSyncCronJob(
            $service,
            $this->state,
            $logger,
            function (int $seconds): void {
                $this->sleeps[] = $seconds;
            },
            static fn(): DateTimeImmutable => $now,
            $resolver,
            $matcher,
            $filterOptions,
        );
    }
}
