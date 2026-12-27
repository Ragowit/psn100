<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbAgeRating;
use PSN100\Igdb\IgdbRelation;

require_once __DIR__ . '/TestCase.php';

final class IgdbAgeRatingTest extends TestCase
{
    public function testFormatsRatingsWithOrganization(): void
    {
        $cases = [
            ['PEGI', 'Eighteen', 'PEGI 18'],
            ['PEGI', '3', 'PEGI 3'],
            ['ESRB', 'E10', 'ESRB E10'],
            ['CERO', 'CERO_A', 'CERO A'],
            ['CLASS_IND', 'CLASS_IND_Twelve', 'CLASS_IND 12'],
            ['GRAC', 'GRAC_All', 'GRAC All'],
            ['USK', 'USK 16', 'USK 16'],
            ['ACB', 'MA15+', 'ACB MA15+'],
            ['PEGI', 'PEGI', 'PEGI PEGI'],
        ];

        foreach ($cases as [$organization, $rating, $expected]) {
            $this->assertSame(
                $expected,
                IgdbAgeRating::displayName(['rating' => $rating, 'organization' => ['name' => $organization]])
            );
        }
    }

    public function testKeepsRatingWithoutOrganizationAndSkipsEmptyRating(): void
    {
        $this->assertSame('12', IgdbAgeRating::displayName(['rating' => 'Twelve']));
        $this->assertSame(null, IgdbAgeRating::displayName(['rating' => ' ', 'organization' => ['name' => 'PEGI']]));
        $this->assertSame(null, IgdbAgeRating::displayName(['organization' => ['name' => 'PEGI']]));
    }

    public function testSkipsMalformedRatings(): void
    {
        $relations = IgdbAgeRating::relations(['age_ratings' => [
            'not an array',
            ['rating_category' => 3],
            ['rating_category' => ['id' => 0, 'rating' => 'M', 'organization' => ['name' => 'ESRB']]],
            ['rating_category' => ['id' => 9, 'organization' => ['name' => 'ESRB']]],
            ['rating_category' => ['id' => 2, 'rating' => 'Seven', 'organization' => ['name' => 'PEGI']]],
        ]]);

        $this->assertSame(1, count($relations));
        $this->assertSame(IgdbRelation::AgeRating, $relations[0]->relation);
        $this->assertSame(2, $relations[0]->entityId);
        $this->assertSame('PEGI 7', $relations[0]->entityName);
        $this->assertSame([], IgdbAgeRating::relations(['age_ratings' => 'x']));
        $this->assertSame([], IgdbAgeRating::relations([]));
    }
}
