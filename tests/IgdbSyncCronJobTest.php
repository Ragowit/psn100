<?php

declare(strict_types=1);

use PSN100\Cron\IgdbSyncCronJob;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbHttpResponse;
use PSN100\Igdb\IgdbHttpTransport;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbReference;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSubmissionKind;
use PSN100\Igdb\IgdbSubmissionRepository;

require_once __DIR__ . '/MysqlTestCase.php';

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

final class IgdbSyncCronJobTest extends MysqlTestCase
{
    private IgdbStateRepository $state;

    /** @var list<int> */
    private array $sleeps = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->state = new IgdbStateRepository($this->database);
        $this->sleeps = [];
        $this->fixture->addGame('NPWR00001_00', ['name' => 'Linked Game']);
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
        $this->assertSame(3, $this->fixture->fetchValue("SELECT COUNT(*) FROM log WHERE message LIKE 'IGDB sync (%'"));
    }

    public function testLooksUpVisitorSubmissionsEveryRun(): void
    {
        $this->fixture->addGame('NPWR00002_00');
        $submissions = new IgdbSubmissionRepository($this->database);
        $submissions->create('NPWR00002_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(9), null, 'a');

        $this->createJob(new IgdbSyncCronJobTestTransport(), new DateTimeImmutable('2026-12-20 12:00:00'))->run();

        $this->assertSame([], $submissions->findPendingLookups(10), 'The submission was looked up (IGDB returned nothing).');
    }

    public function testMatchesAutomaticallyBeforeFetchingNewLinks(): void
    {
        $this->fixture->addGame('NPWR00002_00', ['name' => 'Some Game']);
        $this->state->setTime(IgdbStateRepository::LAST_FULL_SYNC, new DateTimeImmutable('2026-12-19 12:00:00'));
        $this->state->setTime(IgdbStateRepository::LAST_CHANGED_SYNC, new DateTimeImmutable('2026-12-20 11:00:00'));
        $transport = new IgdbSyncCronJobTestTransport();

        $this->createJob($transport, new DateTimeImmutable('2026-12-20 12:00:00'))->run();

        $this->assertCount(2, $transport->bodies);
        $this->assertStringContainsString('search "Some Game";', $transport->bodies[0]);
        $this->assertStringContainsString('where id = (1)', $transport->bodies[1]);
    }

    public function testStoresFilterOptionsAfterBothKindsOfRun(): void
    {
        $now = new DateTimeImmutable('2026-12-20 12:00:00');

        $this->createJob(new IgdbSyncCronJobTestTransport(), $now)->run();
        $this->assertTrue($this->state->get('filter_options:genre') !== null, 'Stored after a full refresh.');

        $this->state->delete('filter_options:genre');
        $this->createJob(new IgdbSyncCronJobTestTransport(), $now->modify('+10 minutes'))->run();
        $this->assertTrue($this->state->get('filter_options:genre') !== null, 'Stored after an ordinary run.');
    }

    private function countChangedQueries(IgdbSyncCronJobTestTransport $transport): int
    {
        return count(array_filter($transport->bodies, static fn(string $b): bool => str_contains($b, 'updated_at >')));
    }

    private function createJob(IgdbSyncCronJobTestTransport $transport, DateTimeImmutable $now): IgdbSyncCronJob
    {
        return new IgdbSyncCronJob(
            $this->database,
            new IgdbClient(new IgdbConfig('id', 'secret'), $transport, $this->state, static function (float $seconds): void {
            }),
            function (int $seconds): void {
                $this->sleeps[] = $seconds;
            },
            static fn(): DateTimeImmutable => $now
        );
    }
}
