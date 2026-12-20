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
