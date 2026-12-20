<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbApiException;
use PSN100\Igdb\IgdbAutoMatcher;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbHttpResponse;
use PSN100\Igdb\IgdbHttpTransport;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbMatchRepository;
use PSN100\Igdb\IgdbMatchResult;
use PSN100\Igdb\IgdbReference;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSubmissionKind;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\Psn100Logger;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

/**
 * Answers multiquery requests from a map of search term => IGDB games.
 */
final class IgdbAutoMatcherTestTransport implements IgdbHttpTransport
{
    /** @var list<string> */
    public array $bodies = [];

    /** @var (Closure(): void)|null */
    public ?Closure $beforeAnswer = null;

    /**
     * @param array<string, list<array<string, mixed>>> $gamesBySearch
     */
    public function __construct(private array $gamesBySearch, private int $status = 200)
    {
    }

    public function post(string $url, array $headers, string $body): IgdbHttpResponse
    {
        if (str_contains($url, 'twitch.tv')) {
            return new IgdbHttpResponse(200, '{"access_token":"t","expires_in":5000000}');
        }

        $this->bodies[] = $body;
        if ($this->beforeAnswer !== null) {
            ($this->beforeAnswer)();
        }

        if ($this->status !== 200) {
            return new IgdbHttpResponse($this->status, 'Syntax Error');
        }

        preg_match_all('/query games "(m\d+)" \{ search "((?:[^"\\\\]|\\\\.)*)";/', $body, $matches, PREG_SET_ORDER);
        $parts = [];
        foreach ($matches as [, $name, $search]) {
            $search = stripslashes($search);
            $parts[] = ['name' => $name, 'result' => $this->gamesBySearch[$search] ?? []];
        }

        return new IgdbHttpResponse(200, json_encode($parts, JSON_THROW_ON_ERROR));
    }
}

final class IgdbAutoMatcherTest extends TestCase
{
    private PDO $database;

    private IgdbLinkRepository $links;

    private int $nextTitleId = 1;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->database = IgdbTestDatabase::create();
        $this->database->exec(
            'CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL, name TEXT NOT NULL, '
            . 'platform TEXT NOT NULL)'
        );
        $this->database->exec(
            'CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, owners INTEGER NOT NULL DEFAULT 0, '
            . 'status INTEGER NOT NULL DEFAULT 0)'
        );
        $this->links = new IgdbLinkRepository($this->database);
        $this->nextTitleId = 1;
        $this->now = new DateTimeImmutable('2026-12-20 12:00:00');
    }

    public function testLinksTheOnlyGameWithTheSameNameOnThePlatform(): void
    {
        $this->addTitle('NPWR00001_00', 'ASTRO BOT™ (PS5)', 'PS5');
        $transport = new IgdbAutoMatcherTestTransport([
            'ASTRO BOT' => [
                $this->game(255000, 'Astro Bot', [167]),
                $this->game(1, 'Astro Bot Rescue Mission', [48]),
            ],
        ]);

        $this->assertSame(1, $this->createMatcher($transport)->matchDue());

        $link = $this->links->find('NPWR00001_00');
        $this->assertSame(255000, $link?->igdbGameId);
        $this->assertSame(IgdbLinkSource::Automatic, $link?->source);
        $this->assertSame([IgdbMatchResult::Linked->value, 1], $this->attempt('NPWR00001_00'));
        $this->assertStringContainsString('where platforms = (167);', $transport->bodies[0]);
    }

    public function testMatchesAlternativeNames(): void
    {
        $this->addTitle('NPWR00001_00', 'Biohazard 4', 'PS4');
        $game = $this->game(974, 'Resident Evil 4', [48]);
        $game['alternative_names'] = [['id' => 5, 'name' => 'Biohazard 4']];

        $this->createMatcher(new IgdbAutoMatcherTestTransport(['Biohazard 4' => [$game]]))->matchDue();

        $this->assertSame(974, $this->links->find('NPWR00001_00')?->igdbGameId);
    }

    public function testLeavesAmbiguousNamesForPeople(): void
    {
        $this->addTitle('NPWR00001_00', 'DOOM', 'PS4');
        $transport = new IgdbAutoMatcherTestTransport([
            'DOOM' => [$this->game(7351, 'Doom', [48]), $this->game(673, 'Doom', [48, 6])],
        ]);

        $this->assertSame(0, $this->createMatcher($transport)->matchDue());

        $this->assertSame(null, $this->links->find('NPWR00001_00'));
        $this->assertSame([IgdbMatchResult::Ambiguous->value, 2], $this->attempt('NPWR00001_00'));
    }

    public function testAFullResultPageIsNeverASafeMatch(): void
    {
        $this->addTitle('NPWR00001_00', 'Star Wars', 'PS4');
        $games = [$this->game(1, 'Star Wars', [48])];
        for ($id = 2; $id <= 50; $id++) {
            $games[] = $this->game($id, 'Star Wars Part ' . $id, [48]);
        }

        $this->createMatcher(new IgdbAutoMatcherTestTransport(['Star Wars' => $games]))->matchDue();

        $this->assertSame(null, $this->links->find('NPWR00001_00'));
        $this->assertSame([IgdbMatchResult::Ambiguous->value, 1], $this->attempt('NPWR00001_00'));
    }

    public function testASuggestionSentDuringTheSearchWins(): void
    {
        $this->addTitle('NPWR00001_00', 'Bloodborne', 'PS4');
        $transport = new IgdbAutoMatcherTestTransport(['Bloodborne' => [$this->game(7334, 'Bloodborne', [48])]]);
        $transport->beforeAnswer = function (): void {
            new IgdbSubmissionRepository($this->database)
                ->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(9), null, 'a');
        };

        $this->assertSame(0, $this->createMatcher($transport)->matchDue());

        $this->assertSame(null, $this->links->find('NPWR00001_00'));
    }

    public function testIgnoresOtherPlatformsEditionsAndAddOns(): void
    {
        $this->addTitle('NPWR00001_00', 'Some Game', 'PS4');
        $edition = $this->game(2, 'Some Game', [48]);
        $edition['version_parent'] = 1;
        $dlc = $this->game(3, 'Some Game', [48]);
        $dlc['game_type'] = 1;

        $this->createMatcher(new IgdbAutoMatcherTestTransport([
            'Some Game' => [$this->game(1, 'Some Game', [6]), $edition, $dlc],
        ]))->matchDue();

        $this->assertSame(null, $this->links->find('NPWR00001_00'));
        $this->assertSame([IgdbMatchResult::NoMatch->value, 0], $this->attempt('NPWR00001_00'));
    }

    public function testNeverLinksARejectedGame(): void
    {
        $this->addTitle('NPWR00001_00', 'Bloodborne', 'PS4');
        new IgdbRejectionRepository($this->database)->add('NPWR00001_00', 7334);

        $this->createMatcher(new IgdbAutoMatcherTestTransport([
            'Bloodborne' => [$this->game(7334, 'Bloodborne', [48])],
        ]))->matchDue();

        $this->assertSame(null, $this->links->find('NPWR00001_00'));
        $this->assertSame([IgdbMatchResult::Rejected->value, 1], $this->attempt('NPWR00001_00'));
    }

    public function testSkipsLinkedMergedAndSuggestedListsAndRetriesMonthly(): void
    {
        $this->addTitle('NPWR00001_00', 'Linked', 'PS4');
        $this->links->save('NPWR00001_00', 5, IgdbLinkSource::Admin);
        $this->addTitle('NPWR00002_00', 'Merged', 'PS4', status: 2);
        $this->addTitle('NPWR00003_00', 'Suggested', 'PS4');
        new IgdbSubmissionRepository($this->database)
            ->create('NPWR00003_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(9), null, 'a');
        $this->addTitle('NPWR00004_00', 'Tried', 'PS4');
        $this->addTitle('NPWR00005_00', 'Untried', 'PS4', owners: 1);
        $this->addTitle('NPWR00006_00', 'Popular', 'PS4', owners: 100);

        $repository = new IgdbMatchRepository($this->database);
        $repository->record('NPWR00004_00', IgdbMatchResult::NoMatch, 0, $this->now->modify('-29 days'));
        $due = array_map(
            static fn($candidate): string => $candidate->npCommunicationId,
            $repository->findDue(10, $this->now->modify('-30 days'))
        );
        $this->assertSame(['NPWR00006_00', 'NPWR00005_00'], $due);

        $repository->record('NPWR00004_00', IgdbMatchResult::NoMatch, 0, $this->now->modify('-31 days'));
        $due = array_map(
            static fn($candidate): string => $candidate->npCommunicationId,
            $repository->findDue(10, $this->now->modify('-30 days'))
        );
        $this->assertSame(['NPWR00006_00', 'NPWR00005_00', 'NPWR00004_00'], $due, 'Untried lists first.');
    }

    public function testSendsTenSearchesPerRequestAndEscapesQuotes(): void
    {
        for ($i = 1; $i <= 11; $i++) {
            $this->addTitle(sprintf('NPWR%05d_00', $i), $i === 1 ? 'Say "Hi" \\ Bye' : 'Game ' . $i, 'PS4');
        }
        $transport = new IgdbAutoMatcherTestTransport([
            'Say "Hi" \\ Bye' => [$this->game(42, 'Say "Hi" \\ Bye', [48])],
        ]);

        $this->createMatcher($transport)->matchDue();

        $this->assertCount(2, $transport->bodies);
        $this->assertStringContainsString('search "Say \\"Hi\\" \\\\ Bye";', $transport->bodies[0]);
        $this->assertSame(42, $this->links->find('NPWR00001_00')?->igdbGameId);
        $this->assertSame('11', (string) $this->database->query('SELECT COUNT(*) FROM igdb_match_attempt')->fetchColumn());
    }

    public function testRefusedQueryIsRetriedNextMonthInsteadOfBlockingTheJob(): void
    {
        $this->addTitle('NPWR00001_00', 'Some Game', 'PS4');

        $this->assertSame(0, $this->createMatcher(new IgdbAutoMatcherTestTransport([], 400))->matchDue());

        $this->assertSame([IgdbMatchResult::NoMatch->value, 0], $this->attempt('NPWR00001_00'));
        $this->assertSame(
            '1',
            (string) $this->database->query("SELECT COUNT(*) FROM log WHERE message LIKE 'IGDB automatic match%'")->fetchColumn()
        );
    }

    public function testOtherIgdbErrorsReachTheRetryLoop(): void
    {
        $this->addTitle('NPWR00001_00', 'Some Game', 'PS4');

        try {
            $this->createMatcher(new IgdbAutoMatcherTestTransport([], 500))->matchDue();
            $this->assertTrue(false, 'Expected an exception.');
        } catch (IgdbApiException $exception) {
            $this->assertSame(500, $exception->getCode());
        }

        $this->assertSame(null, $this->attempt('NPWR00001_00'));
    }

    /**
     * @param list<int> $platforms
     * @return array<string, mixed>
     */
    private function game(int $id, string $name, array $platforms): array
    {
        return ['id' => $id, 'name' => $name, 'platforms' => $platforms, 'game_type' => 0];
    }

    private function addTitle(string $np, string $name, string $platform, int $owners = 0, int $status = 0): void
    {
        $title = $this->database->prepare('INSERT INTO trophy_title VALUES (?, ?, ?, ?)');
        $title->execute([$this->nextTitleId++, $np, $name, $platform]);
        $meta = $this->database->prepare('INSERT INTO trophy_title_meta VALUES (?, ?, ?)');
        $meta->execute([$np, $owners, $status]);
    }

    /**
     * @return array{int, int}|null
     */
    private function attempt(string $np): ?array
    {
        $query = $this->database->prepare(
            'SELECT result, matching_games FROM igdb_match_attempt WHERE np_communication_id = ?'
        );
        $query->execute([$np]);
        $row = $query->fetch(PDO::FETCH_NUM);

        return $row === false ? null : [(int) $row[0], (int) $row[1]];
    }

    private function createMatcher(IgdbAutoMatcherTestTransport $transport): IgdbAutoMatcher
    {
        $client = new IgdbClient(
            new IgdbConfig('id', 'secret'),
            $transport,
            new IgdbStateRepository($this->database),
            static function (float $seconds): void {
            },
        );

        return new IgdbAutoMatcher(
            $client,
            new IgdbMatchRepository($this->database),
            $this->links,
            new IgdbRejectionRepository($this->database),
            new Psn100Logger($this->database),
            fn(): DateTimeImmutable => $this->now,
        );
    }
}
