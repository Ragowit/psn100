<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbGameFetcher;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbHttpResponse;
use PSN100\Igdb\IgdbHttpTransport;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSyncService;
use PSN100\Psn100Logger;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

/**
 * Answers IGDB queries from an in-memory list of game rows.
 */
final class IgdbSyncServiceTestTransport implements IgdbHttpTransport
{
    /** @var list<string> */
    public array $queries = [];

    /** @var list<array<string, mixed>> games inside bundles, each with a bundles list */
    public array $bundleContents = [];

    /**
     * @param array<int, array<string, mixed>> $games
     * @param list<int> $changedIds
     */
    public function __construct(public array $games, public array $changedIds = [])
    {
    }

    public function post(string $url, array $headers, string $body): IgdbHttpResponse
    {
        if (str_contains($url, 'twitch.tv')) {
            return new IgdbHttpResponse(200, '{"access_token":"t","expires_in":5000000}');
        }

        $this->queries[] = basename($url) . ': ' . $body;
        if (preg_match('/bundles = \(([0-9,]+)\)/', $body, $bundleMatches) === 1) {
            $bundleIds = array_map(intval(...), explode(',', $bundleMatches[1]));
            $rows = array_values(array_filter(
                $this->bundleContents,
                static fn(array $row): bool => array_intersect($row['bundles'], $bundleIds) !== []
            ));

            return new IgdbHttpResponse(200, json_encode($rows, JSON_THROW_ON_ERROR));
        }

        preg_match('/(?:id|game) = \(([0-9,]+)\)/', $body, $matches);
        $ids = array_map(intval(...), explode(',', $matches[1] ?? ''));

        if (str_contains($body, 'updated_at >')) {
            $field = basename($url) === 'games' ? 'id' : 'game';
            $rows = array_map(
                static fn(int $id): array => [$field => $id],
                basename($url) === 'games' ? array_values(array_intersect($ids, $this->changedIds)) : []
            );

            return new IgdbHttpResponse(200, json_encode($rows, JSON_THROW_ON_ERROR));
        }

        $rows = [];
        foreach ($ids as $id) {
            if (isset($this->games[$id])) {
                $rows[] = $this->games[$id];
            }
        }

        return new IgdbHttpResponse(200, json_encode($rows, JSON_THROW_ON_ERROR));
    }
}

final class IgdbSyncServiceTest extends TestCase
{
    private PDO $database;

    private IgdbLinkRepository $links;

    protected function setUp(): void
    {
        $this->database = IgdbTestDatabase::create();
        $this->links = new IgdbLinkRepository($this->database);
    }

    public function testSyncUnfetchedStoresNewlyLinkedGames(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);
        $transport = new IgdbSyncServiceTestTransport([7334 => IgdbTestDatabase::apiGameRow(7334)]);

        $this->assertSame(1, $this->createService($transport)->syncUnfetched());

        $link = $this->links->find('NPWR07897_00');
        $this->assertSame('Bloodborne', $link?->igdbGameName);
        $this->assertSame([], $this->links->findUnfetchedGameIds());
        $this->assertSame(
            '20',
            (string) $this->database->query('SELECT COUNT(*) FROM igdb_game_entity')->fetchColumn()
        );
        $this->assertSame(
            '2',
            (string) $this->database->query('SELECT COUNT(*) FROM igdb_release_date')->fetchColumn()
        );

        $this->assertSame(0, $this->createService($transport)->syncUnfetched(), 'Second run has nothing to fetch.');
    }

    public function testBundleGetsEarliestFirstReleaseOfItsGames(): void
    {
        $this->links->save('NPWR05974_00', 90628, IgdbLinkSource::Admin);
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);
        $bundle = IgdbTestDatabase::apiGameRow(90628, 'Diablo III: Eternal Collection');
        $bundle['game_type'] = ['id' => 3, 'type' => 'Bundle'];
        $bundle['first_release_date'] = 1498521600; // 2017-06-27
        $transport = new IgdbSyncServiceTestTransport([90628 => $bundle, 7334 => IgdbTestDatabase::apiGameRow(7334)]);
        $transport->bundleContents = [
            ['bundles' => [90628, 5], 'first_release_date' => 1408406400], // 2014-08-19
            ['bundles' => [90628], 'first_release_date' => 1498521600], // 2017-06-27
            ['bundles' => [5], 'first_release_date' => 946684800], // another bundle: ignored
        ];

        $this->assertSame(2, $this->createService($transport)->syncUnfetched());

        $dates = $this->database->query('SELECT id, first_release_date FROM igdb_game ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertSame(['7334' => '2015-03-24', '90628' => '2014-08-19'], array_map(strval(...), $dates));
        $this->assertSame(1, count(array_filter($transport->queries, static fn(string $q): bool => str_contains($q, 'bundles = ('))));
    }

    public function testBundleCountsContainedGamesWithTheirOriginalsDate(): void
    {
        $this->links->save('NPWR05974_00', 23954, IgdbLinkSource::Admin);
        $bundle = IgdbTestDatabase::apiGameRow(23954, "Assassin's Creed: The Ezio Collection");
        $bundle['game_type'] = ['type' => 'Bundle'];
        $bundle['first_release_date'] = 1479168000; // 2016-11-15
        $transport = new IgdbSyncServiceTestTransport([23954 => $bundle]);
        $transport->bundleContents = [
            // DLC, 2010-01-28, of Assassin's Creed II (2009-11-17)
            ['bundles' => [23954], 'first_release_date' => 1264636800, 'parent_game' => ['first_release_date' => 1258416000]],
            // remaster without a date of its own, of a 2010-11-16 original
            ['bundles' => [23954], 'version_parent' => ['first_release_date' => 1289865600]],
            // nothing usable
            ['bundles' => [23954], 'version_parent' => ['id' => 5]],
        ];

        $this->assertSame(1, $this->createService($transport)->syncUnfetched());
        $this->assertSame('2009-11-17', (string) $this->database->query('SELECT first_release_date FROM igdb_game')->fetchColumn());
        $bundleQuery = array_values(array_filter($transport->queries, static fn(string $q): bool => str_contains($q, 'bundles = (')));
        $this->assertStringContainsString('version_parent.first_release_date', $bundleQuery[0]);
        $this->assertFalse(str_contains($bundleQuery[0], 'first_release_date != null'));
    }

    public function testBundleKeepsItsOwnDateWhenItsGamesAreLater(): void
    {
        $this->links->save('NPWR05974_00', 90628, IgdbLinkSource::Admin);
        $bundle = IgdbTestDatabase::apiGameRow(90628, 'Later bundle');
        $bundle['game_type'] = ['type' => 'Bundle'];
        $transport = new IgdbSyncServiceTestTransport([90628 => $bundle]);
        $transport->bundleContents = [['bundles' => [90628], 'first_release_date' => 1498521600]];

        $this->assertSame(1, $this->createService($transport)->syncUnfetched());
        $this->assertSame('2015-03-24', (string) $this->database->query('SELECT first_release_date FROM igdb_game')->fetchColumn());
    }

    public function testResavingReplacesOldRelations(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);
        $transport = new IgdbSyncServiceTestTransport([7334 => IgdbTestDatabase::apiGameRow(7334)]);
        $this->createService($transport)->syncAll();

        $row = IgdbTestDatabase::apiGameRow(7334, 'Bloodborne (renamed)');
        $row['genres'] = [['id' => 12, 'name' => 'RPG']];
        $transport->games[7334] = $row;
        $this->createService($transport)->syncAll();

        $this->assertSame('Bloodborne (renamed)', $this->links->find('NPWR07897_00')?->igdbGameName);
        $this->assertSame(
            'RPG',
            (string) $this->database->query('SELECT name FROM igdb_entity WHERE type = 1')->fetchColumn()
        );
        $this->assertSame(
            '1',
            (string) $this->database->query('SELECT COUNT(*) FROM igdb_game_entity WHERE relation = 1')->fetchColumn()
        );
    }

    public function testMissingGameIsFlaggedAndLoggedOnce(): void
    {
        $this->links->save('NPWR00001_00', 999, IgdbLinkSource::Admin);
        $transport = new IgdbSyncServiceTestTransport([]);

        $this->createService($transport)->syncUnfetched();
        $this->createService($transport)->syncAll();

        $this->assertTrue($this->links->find('NPWR00001_00')?->missingOnIgdb === true);
        $this->assertSame([], $this->links->findUnfetchedGameIds(), 'Missing games are not retried every run.');
        $this->assertSame('1', (string) $this->database->query('SELECT COUNT(*) FROM log')->fetchColumn());

        $transport->games[999] = IgdbTestDatabase::apiGameRow(999, 'Now on IGDB');
        $this->createService($transport)->syncAll();

        $this->assertFalse($this->links->find('NPWR00001_00')?->missingOnIgdb ?? true);
    }

    public function testUnusableGameRowIsSkippedInsteadOfFailingTheRun(): void
    {
        $this->links->save('NPWR00001_00', 7334, IgdbLinkSource::Admin);
        $this->links->save('NPWR00002_00', 999, IgdbLinkSource::Admin);
        $transport = new IgdbSyncServiceTestTransport([
            7334 => IgdbTestDatabase::apiGameRow(7334),
            999 => ['id' => 999, 'name' => ''],
        ]);

        $this->assertSame(1, $this->createService($transport)->syncUnfetched());

        $this->assertSame('Bloodborne', $this->links->find('NPWR00001_00')?->igdbGameName);
        $this->assertTrue($this->links->find('NPWR00002_00')?->missingOnIgdb === true);
        $this->assertStringContainsString(
            'IGDB has no usable game with ID 999.',
            (string) $this->database->query('SELECT message FROM log')->fetchColumn()
        );
    }

    public function testSyncChangedOnlyRefetchesChangedGames(): void
    {
        $this->links->save('NPWR00001_00', 1, IgdbLinkSource::Admin);
        $this->links->save('NPWR00002_00', 2, IgdbLinkSource::Admin);
        $transport = new IgdbSyncServiceTestTransport(
            [1 => IgdbTestDatabase::apiGameRow(1, 'One'), 2 => IgdbTestDatabase::apiGameRow(2, 'Two')],
            [2]
        );
        $this->createService($transport)->syncUnfetched();
        $transport->games[1] = IgdbTestDatabase::apiGameRow(1, 'One changed');
        $transport->games[2] = IgdbTestDatabase::apiGameRow(2, 'Two changed');

        $this->assertSame(1, $this->createService($transport)->syncChanged(new DateTimeImmutable('-1 day')));

        $this->assertSame('One', $this->links->find('NPWR00001_00')?->igdbGameName);
        $this->assertSame('Two changed', $this->links->find('NPWR00002_00')?->igdbGameName);
    }

    public function testSyncAllRemovesGamesNoLongerLinked(): void
    {
        $this->links->save('NPWR00001_00', 1, IgdbLinkSource::Admin);
        $transport = new IgdbSyncServiceTestTransport([1 => IgdbTestDatabase::apiGameRow(1)]);
        $this->createService($transport)->syncUnfetched();

        $this->links->remove('NPWR00001_00');
        $this->createService($transport)->syncAll();

        foreach (['igdb_game', 'igdb_game_entity', 'igdb_release_date', 'igdb_entity'] as $table) {
            $this->assertSame(
                '0',
                (string) $this->database->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(),
                $table . ' should be empty.'
            );
        }
    }

    private function createService(IgdbSyncServiceTestTransport $transport): IgdbSyncService
    {
        $client = new IgdbClient(
            new IgdbConfig('id', 'secret'),
            $transport,
            new IgdbStateRepository($this->database),
            static function (float $seconds): void {
            },
        );

        return new IgdbSyncService(
            new IgdbGameFetcher($client),
            new IgdbGameRepository($this->database),
            $this->links,
            new Psn100Logger($this->database),
        );
    }
}
