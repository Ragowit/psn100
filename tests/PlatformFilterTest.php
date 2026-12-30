<?php

declare(strict_types=1);

use PSN100\FilterCheckbox;
use PSN100\Platform;
use PSN100\PlatformFilter;

require_once __DIR__ . '/TestCase.php';

final class PlatformFilterTest extends TestCase
{
    public function testReadsThePlatformsFromTheAddress(): void
    {
        $filter = PlatformFilter::fromQuery(
            ['ps5' => 'true', 'pc' => '1', 'ps4' => 'false', 'ps3' => '', 'psvr' => ['true'], 'ps6' => 'true']
        );

        $this->assertFalse($filter->isEmpty());
        $this->assertSame(['pc' => 'true', 'ps5' => 'true'], $filter->getQuery());
        $this->assertSame($filter->getQuery(), PlatformFilter::fromQuery($filter->getQuery())->getQuery());
    }

    public function testEveryGamePassesAnEmptyFilter(): void
    {
        $filter = PlatformFilter::fromQuery([]);

        $this->assertTrue($filter->isEmpty());
        $this->assertSame([], $filter->getQuery());
        $this->assertSame('TRUE', $filter->toSql());
    }

    public function testFindsTheGamesOnAnyOfThePlatforms(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->exec(
            "CREATE TABLE trophy_title (id INTEGER, platform TEXT);
            INSERT INTO trophy_title VALUES (1, 'PS4'), (2, 'PS4,PS5'), (3, 'PSVITA'), (4, 'PSVR'), (5, 'PS4,PSVR'),
                (6, 'PS5,PSVR2'), (7, 'PC'), (8, 'PS3')"
        );
        $expected = [
            [[], [1, 2, 3, 4, 5, 6, 7, 8]],
            [[Platform::Ps4], [1, 2, 5]],
            [[Platform::PsVr], [4, 5]],
            [[Platform::PsVr2], [6]],
            [[Platform::PsVita, Platform::Pc], [3, 7]],
        ];

        foreach ($expected as [$platforms, $ids]) {
            $filter = new PlatformFilter($platforms);
            // The "AND" shows that the condition can stand next to others.
            $found = $database->query("SELECT id FROM trophy_title tt WHERE id > 0 AND {$filter->toSql()} ORDER BY id");

            $this->assertSame($ids, array_map(intval(...), $found->fetchAll(PDO::FETCH_COLUMN)));
        }
    }

    public function testHasACheckboxForEachPlatform(): void
    {
        $checkboxes = new PlatformFilter([Platform::Ps5, Platform::PsVr2])->getCheckboxes();

        $this->assertSame(
            ['pc' => 'PC', 'ps3' => 'PS3', 'ps4' => 'PS4', 'ps5' => 'PS5', 'psvita' => 'PSVITA', 'psvr' => 'PSVR', 'psvr2' => 'PSVR2'],
            array_column($checkboxes, 'label', 'name')
        );
        $this->assertSame(
            ['ps5', 'psvr2'],
            array_column(array_filter($checkboxes, static fn (FilterCheckbox $checkbox): bool => $checkbox->isChecked), 'name')
        );
    }
}
