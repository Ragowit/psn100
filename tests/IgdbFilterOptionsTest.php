<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbEntityType;
use PSN100\Igdb\IgdbFilterFormBuilder;
use PSN100\Igdb\IgdbFilterOption;
use PSN100\Igdb\IgdbFilterOptionRepository;
use PSN100\Igdb\IgdbFilterOptionsController;
use PSN100\Igdb\IgdbGameListFilter;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbRelation;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\IpRateLimitService;
use PSN100\JsonResponseEmitter;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

final class IgdbFilterOptionsTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        $this->database = IgdbTestDatabase::create();
        $this->database->exec(
            <<<'SQL'
            CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, status INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE ip_rate_limit (bucket_key TEXT PRIMARY KEY, window_start TEXT NOT NULL, request_count INTEGER NOT NULL);
            SQL
        );

        $this->addEntity(IgdbEntityType::Genre, 5, 'Shooter');
        $this->addEntity(IgdbEntityType::Genre, 10, 'Racing');
        $this->addEntity(IgdbEntityType::Genre, 31, 'Adventure');
        $this->addEntity(IgdbEntityType::Company, 100, 'Insomniac Games');
        $this->addEntity(IgdbEntityType::Company, 101, '100%_Studio');
        $this->addEntity(IgdbEntityType::Company, 102, 'Unused Studio');

        // Two trophy lists share IGDB game 1; NPWR00003 is merged and must not be counted.
        $this->addTitle('NPWR00001_00', 1, 0);
        $this->addTitle('NPWR00002_00', 1, 0);
        $this->addTitle('NPWR00003_00', 2, 2);
        $this->addTitle('NPWR00004_00', 3, 0);
        $this->addRelations(1, IgdbRelation::Genre, [5, 10]);
        $this->addRelations(2, IgdbRelation::Genre, [31]);
        $this->addRelations(3, IgdbRelation::Genre, [5]);
        $this->addRelations(1, IgdbRelation::Developer, [100]);
        $this->addRelations(3, IgdbRelation::Developer, [101]);
        $this->addRelations(3, IgdbRelation::Publisher, [100]);
    }

    public function testListsValuesByNameWithoutMergedTitles(): void
    {
        $this->assertSame(
            [['id' => 10, 'name' => 'Racing', 'count' => 2], ['id' => 5, 'name' => 'Shooter', 'count' => 3]],
            $this->serialize($this->repository()->findAll(IgdbRelation::Genre))
        );
        $this->assertSame(
            [['id' => 100, 'name' => 'Insomniac Games', 'count' => 1]],
            $this->serialize($this->repository()->findAll(IgdbRelation::Publisher))
        );
    }

    public function testListsAgeRatingsByOrganizationAndAge(): void
    {
        foreach ([[12, 'PEGI 18'], [3, 'ESRB E'], [10, 'PEGI 12'], [8, 'PEGI 3'], [6, 'ESRB M'], [4, 'ESRB E10+']] as [$id, $name]) {
            $this->addEntity(IgdbEntityType::AgeRatingCategory, $id, $name);
        }
        $this->addRelations(1, IgdbRelation::AgeRating, [3, 8, 12]);
        $this->addRelations(3, IgdbRelation::AgeRating, [4, 6, 10]);

        $this->assertSame(
            ['ESRB E', 'ESRB E10+', 'ESRB M', 'PEGI 3', 'PEGI 12', 'PEGI 18'],
            array_column($this->serialize($this->repository()->findAll(IgdbRelation::AgeRating)), 'name')
        );
    }

    public function testListedValuesAreReadFromTheStoredCountsWhileFresh(): void
    {
        $now = 1_800_000_000;
        $repository = new IgdbFilterOptionRepository($this->database, null, static function () use (&$now): int {
            return $now;
        });

        $this->assertSame(8, $repository->refreshListedOptions(), 'Genres, themes, game modes, perspectives, age ratings and languages.');

        // A new list with a new genre is not counted until the next refresh.
        $this->addEntity(IgdbEntityType::Genre, 12, 'Role-playing (RPG)');
        $this->addTitle('NPWR00005_00', 4, 0);
        $this->addRelations(4, IgdbRelation::Genre, [12]);

        $stored = [['id' => 10, 'name' => 'Racing', 'count' => 2], ['id' => 5, 'name' => 'Shooter', 'count' => 3]];
        $this->assertSame($stored, $this->serialize($repository->findAll(IgdbRelation::Genre)));
        $this->assertSame([], $this->serialize($repository->findAll(IgdbRelation::Theme)));

        $now += IgdbFilterOptionRepository::LISTED_OPTIONS_MAX_AGE_SECONDS + 1;
        $this->assertSame(
            [$stored[0], ['id' => 12, 'name' => 'Role-playing (RPG)', 'count' => 1], $stored[1]],
            $this->serialize($repository->findAll(IgdbRelation::Genre)),
            'Stale stored values are counted live.'
        );

        $repository->refreshListedOptions();
        $this->assertCount(3, $repository->findAll(IgdbRelation::Genre));
    }

    public function testDamagedStoredValuesAreCountedLive(): void
    {
        new IgdbStateRepository($this->database)->set(
            'filter_options:genre',
            '{"refreshed_at":' . time() . ',"options":[{"id":"5","name":"Shooter","count":3}]}'
        );

        $this->assertSame(
            [['id' => 10, 'name' => 'Racing', 'count' => 2], ['id' => 5, 'name' => 'Shooter', 'count' => 3]],
            $this->serialize($this->repository()->findAll(IgdbRelation::Genre))
        );
    }

    public function testSearchesNamesAndTreatsWildcardsAsText(): void
    {
        $repository = $this->repository();

        $this->assertSame(
            [['id' => 100, 'name' => 'Insomniac Games', 'count' => 2]],
            $this->serialize($repository->search(IgdbRelation::Developer, ' insom '))
        );
        $this->assertSame([101], array_map(static fn(IgdbFilterOption $o): int => $o->id, $repository->search(IgdbRelation::Developer, '%_')));
        $this->assertSame([], $repository->search(IgdbRelation::Developer, 'Unused'));

        $threw = false;
        try {
            (void) $repository->search(IgdbRelation::Developer, 'a');
        } catch (InvalidArgumentException) {
            $threw = true;
        }
        $this->assertTrue($threw);
    }

    public function testFindsSelectedValuesInOrderAlsoWithoutTitles(): void
    {
        $this->assertSame(
            [
                ['id' => 102, 'name' => 'Unused Studio', 'count' => 0],
                ['id' => 100, 'name' => 'Insomniac Games', 'count' => 2],
                ['id' => 999, 'name' => '#999', 'count' => 0],
            ],
            $this->serialize($this->repository()->findByIds(IgdbRelation::Developer, [102, 100, 999]))
        );
    }

    public function testBuildsFormGroupsInDisplayOrder(): void
    {
        $filter = IgdbGameListFilter::fromQuery(['genre' => '31', 'developer' => '100', 'exact' => 'developer']);
        $groups = new IgdbFilterFormBuilder($this->repository())->build($filter);

        $this->assertSame(
            ['Genres', 'Developers', 'Publishers', 'Game modes', 'Themes', 'Player perspectives', 'Series', 'Franchises', 'Age ratings', 'Audio languages', 'Subtitle languages', 'Interface languages'],
            array_map(static fn($group): string => $group->label(), $groups)
        );
        // Adventure only belongs to a merged list, so it is added because it is selected.
        $this->assertSame([31, 10, 5], array_map(static fn(IgdbFilterOption $o): int => $o->id, $groups[0]->options));
        $this->assertTrue($groups[0]->isSelected($groups[0]->options[0]));
        $this->assertFalse($groups[0]->isSelected($groups[0]->options[1]));
        $this->assertFalse($groups[0]->isSearchable());
        $this->assertSame('genre[]', $groups[0]->fieldName());

        $this->assertTrue($groups[1]->isSearchable());
        $this->assertTrue($groups[1]->exact);
        $this->assertSame([100], array_map(static fn(IgdbFilterOption $o): int => $o->id, $groups[1]->options));
        $this->assertSame([], $groups[2]->options);
    }

    public function testControllerAnswersSearchesAndRejectsBadInput(): void
    {
        [$status, $payload] = $this->call(['relation' => 'developer', 'q' => 'insom']);
        $this->assertSame(200, $status);
        $this->assertSame(['status' => 'ok', 'options' => [['id' => 100, 'name' => 'Insomniac Games', 'count' => 2]]], $payload);

        $this->assertSame(400, $this->call(['relation' => 'platform', 'q' => 'insom'])[0]);
        $this->assertSame(400, $this->call(['relation' => 'developer', 'q' => 'i'])[0]);
        $this->assertSame(400, $this->call(['relation' => 'developer', 'q' => ['insom']])[0]);
        $this->assertSame(400, $this->call(['relation' => 'developer', 'q' => "\xff\xfe"])[0]);
    }

    public function testControllerIsRateLimited(): void
    {
        for ($index = 0; $index < 60; $index++) {
            $this->assertSame(200, $this->call(['relation' => 'genre', 'q' => 'sho'], '192.0.2.60')[0]);
        }

        [$status, $payload] = $this->call(['relation' => 'genre', 'q' => 'sho'], '192.0.2.60');
        $this->assertSame(429, $status);
        $this->assertSame('error', $payload['status'] ?? null);
        $this->assertSame(200, $this->call(['relation' => 'genre', 'q' => 'sho'], '192.0.2.61')[0]);
    }

    /**
     * @param array<string, mixed> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(array $query, string $ip = '192.0.2.10'): array
    {
        $controller = new IgdbFilterOptionsController(
            $this->repository(),
            new JsonResponseEmitter(),
            new IpRateLimitService($this->database)
        );

        header_remove();
        ob_start();
        $controller->handle($query, ['REMOTE_ADDR' => $ip]);
        $output = (string) ob_get_clean();
        $status = http_response_code();
        http_response_code(200);

        $payload = json_decode($output, true);

        return [is_int($status) ? $status : 0, is_array($payload) ? $payload : []];
    }

    private function repository(): IgdbFilterOptionRepository
    {
        return new IgdbFilterOptionRepository($this->database);
    }

    /**
     * @param list<IgdbFilterOption> $options
     * @return list<array{id: int, name: string, count: int}>
     */
    private function serialize(array $options): array
    {
        return array_map(static fn(IgdbFilterOption $option): array => $option->jsonSerialize(), $options);
    }

    private function addEntity(IgdbEntityType $type, int $id, string $name): void
    {
        $this->database->prepare('INSERT INTO igdb_entity (type, id, name) VALUES (?, ?, ?)')
            ->execute([$type->value, $id, $name]);
    }

    private function addTitle(string $np, int $igdbId, int $status): void
    {
        $this->database->prepare('INSERT INTO trophy_title_meta (np_communication_id, status) VALUES (?, ?)')
            ->execute([$np, $status]);
        new IgdbLinkRepository($this->database)->save($np, $igdbId, IgdbLinkSource::Admin);
    }

    /**
     * @param list<int> $entityIds
     */
    private function addRelations(int $igdbId, IgdbRelation $relation, array $entityIds): void
    {
        foreach ($entityIds as $position => $entityId) {
            $this->database->prepare(
                'INSERT INTO igdb_game_entity (igdb_game_id, relation, entity_type, entity_id, position) VALUES (?, ?, ?, ?, ?)'
            )->execute([$igdbId, $relation->value, $relation->entityType()->value, $entityId, $position]);
        }
    }
}
