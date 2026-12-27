<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbApiException;
use PSN100\Igdb\IgdbGameParser;
use PSN100\Igdb\IgdbRelation;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

final class IgdbGameParserTest extends TestCase
{
    public function testParsesNamesDatesAndUrl(): void
    {
        $game = new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(7334));

        $this->assertSame(7334, $game->id);
        $this->assertSame('Bloodborne', $game->name);
        $this->assertSame('https://www.igdb.com/games/bloodborne', $game->url);
        $this->assertSame('2015-03-24', $game->firstReleaseDate?->format('Y-m-d'));
    }

    public function testSplitsCompaniesIntoDevelopersAndPublishers(): void
    {
        $game = new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(1));

        $this->assertSame(['FromSoftware', 'Japan Studio'], $this->names($game->relations, IgdbRelation::Developer));
        $this->assertSame(
            ['Sony Interactive Entertainment', 'Japan Studio'],
            $this->names($game->relations, IgdbRelation::Publisher)
        );
    }

    public function testMergesMainFranchiseWithFranchisesWithoutDuplicates(): void
    {
        $game = new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(1));

        $this->assertSame(
            ['Soulsborne', 'FromSoftware Action RPGs'],
            $this->names($game->relations, IgdbRelation::Franchise)
        );
        $this->assertSame(['Bloodborne'], $this->names($game->relations, IgdbRelation::Series));
    }

    public function testReadsAgeRatingsWithOrganization(): void
    {
        $game = new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(1));

        $this->assertSame(['PEGI 16', 'ESRB M'], $this->names($game->relations, IgdbRelation::AgeRating));
        $this->assertSame(
            [4, 11],
            array_values(array_map(
                static fn(\PSN100\Igdb\IgdbGameRelation $item): int => $item->entityId,
                array_filter($game->relations, static fn($item): bool => $item->relation === IgdbRelation::AgeRating)
            ))
        );
    }

    public function testSplitsLanguagesBySupportType(): void
    {
        $game = new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(1));

        $this->assertSame(['English'], $this->names($game->relations, IgdbRelation::AudioLanguage));
        $this->assertSame(['English', 'Japanese'], $this->names($game->relations, IgdbRelation::SubtitleLanguage));
        $this->assertSame(['English'], $this->names($game->relations, IgdbRelation::InterfaceLanguage));
    }

    public function testRecognizesBundles(): void
    {
        $row = IgdbTestDatabase::apiGameRow(1);
        $this->assertFalse(new IgdbGameParser()->parse($row)->isBundle);

        $row['game_type'] = ['id' => 3, 'type' => 'Bundle'];
        $this->assertTrue(new IgdbGameParser()->parse($row)->isBundle);

        $row['game_type'] = 3;
        $this->assertFalse(new IgdbGameParser()->parse($row)->isBundle);
    }

    public function testRemasterAndPortGetTheirOriginalsDate(): void
    {
        $row = IgdbTestDatabase::apiGameRow(221823, "Assassin's Creed Brotherhood");
        $row['first_release_date'] = 1479168000; // 2016-11-15
        $row['version_parent'] = ['id' => 1, 'first_release_date' => 1289865600]; // 2010-11-16
        $parser = new IgdbGameParser();

        $this->assertSame('2016-11-15', $parser->parse($row)->firstReleaseDate?->format('Y-m-d'), 'Only remasters.');

        $row['game_type'] = ['type' => 'Remaster'];
        $this->assertSame('2010-11-16', $parser->parse($row)->firstReleaseDate?->format('Y-m-d'));

        unset($row['version_parent']);
        $row['parent_game'] = ['id' => 1, 'first_release_date' => 1258416000]; // 2009-11-17
        $this->assertSame('2009-11-17', $parser->parse($row)->firstReleaseDate?->format('Y-m-d'));

        $row['parent_game'] = ['id' => 1, 'first_release_date' => 1500000000]; // later: own date wins
        $this->assertSame('2016-11-15', $parser->parse($row)->firstReleaseDate?->format('Y-m-d'));

        $row['parent_game'] = ['id' => 1, 'first_release_date' => 1258416000]; // 2009-11-17
        $row['game_type'] = ['type' => 'Port'];
        $this->assertSame('2009-11-17', $parser->parse($row)->firstReleaseDate?->format('Y-m-d'));
        $row['game_type'] = ['type' => 'Remake'];
        $this->assertSame('2016-11-15', $parser->parse($row)->firstReleaseDate?->format('Y-m-d'), 'A remake keeps its own date.');

        $row['game_type'] = ['type' => 'Remaster'];
        unset($row['first_release_date'], $row['parent_game']);
        $this->assertSame(null, $parser->parse($row)->firstReleaseDate);
        $this->assertStringContainsString('version_parent.first_release_date', IgdbGameParser::FIELDS);
    }

    public function testKeepsEarliestDatedReleasePerPlatform(): void
    {
        $game = new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(1));

        $this->assertSame([48, 167], array_keys($game->releaseDates));
        $this->assertSame('2015-03-24', $game->releaseDates[48]->format('Y-m-d'));
        $this->assertSame('2020-11-12', $game->releaseDates[167]->format('Y-m-d'));
    }

    public function testBuildsUrlFromSlugWhenUrlIsNotIgdb(): void
    {
        $row = IgdbTestDatabase::apiGameRow(1);
        $row['url'] = 'javascript:alert(1)';

        $this->assertSame('https://www.igdb.com/games/bloodborne', new IgdbGameParser()->parse($row)->url);

        $row['slug'] = '"><script>';
        $this->assertSame('', new IgdbGameParser()->parse($row)->url);
    }

    public function testMissingOptionalFieldsGiveEmptyData(): void
    {
        $game = new IgdbGameParser()->parse(['id' => 5, 'name' => 'Minimal']);

        $this->assertSame(null, $game->firstReleaseDate);
        $this->assertSame([], $game->relations);
        $this->assertSame([], $game->releaseDates);
    }

    public function testRejectsRowWithoutId(): void
    {
        try {
            $unused = new IgdbGameParser()->parse(['name' => 'No id']);
            $this->fail('Expected IgdbApiException.');
        } catch (IgdbApiException) {
            $this->assertTrue(true);
        }
    }

    /**
     * @param list<\PSN100\Igdb\IgdbGameRelation> $relations
     * @return list<string>
     */
    private function names(array $relations, IgdbRelation $relation): array
    {
        $names = [];
        foreach ($relations as $item) {
            if ($item->relation === $relation) {
                $names[] = $item->entityName;
            }
        }

        return $names;
    }
}
