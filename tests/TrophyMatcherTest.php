<?php

declare(strict_types=1);

use PSN100\Image\PsnImageType;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\TrophyMatcher;

require_once __DIR__ . '/TestCase.php';

final class TrophyMatcherTest extends TestCase
{
    public function testTrophiesArePairedByWhatOnlyTheyShare(): void
    {
        $child = self::trophies([
            ['default', 'Platinum', 'a.png'],
            ['default', 'Second', 'c.png'],
            ['001', ' first ', 'b.png'],
            ['001', 'Twice', 'd.png'],
            ['001', 'Twice', 'd.png'],
            ['001', '', PsnImageType::NO_FILE],
            ['001', 'Hidden', 'h1.png', 'Win a race'],
            ['001', 'Hidden', 'h2.png', 'Lose a race'],
        ]);
        $parent = self::trophies([
            ['default', 'PLATINUM', 'a.png'],
            ['default', 'First', 'b.png'],
            ['default', 'Second', 'c.png'],
            ['001', 'Twice', 'd.png'],
            ['001', '', PsnImageType::NO_FILE],
            ['001', '2', 'e.png'],
            ['001', 'Hidden', 'h2.png', 'Lose a race'],
            ['001', 'Hidden', 'h1.png', 'Win a race'],
        ]);

        $pairs = array_map(
            static fn (MergeMethod $method): array => $method->pair($child, $parent),
            MergeMethod::cases()
        );

        $this->assertSame(
            [
                [0 => 0, 1 => 1, 3 => 3, 4 => 4, 5 => 5, 6 => 6, 7 => 7],
                [0 => 0, 1 => 2, 2 => 1, 6 => 7, 7 => 6],
                [0 => 0, 1 => 2, 2 => 1, 6 => 7, 7 => 6],
            ],
            $pairs
        );
    }

    public function testTrophiesThatLookTheSameArePairedOnce(): void
    {
        $child = self::trophies([
            ['default', 'Boat', 'a.png', 'Buy a boat'],
            ['default', 'Auto', 'b.png', 'Buy a car'],
            ['default', 'Flugzeug', 'c.png', 'Flugzeug kaufen'],
            ['default', 'Zug', 'd.png', 'Zug kaufen'],
        ]);
        $parent = self::trophies([
            ['default', 'Train', 'e.png', 'Buy a train'],
            ['default', 'Plane', 'c.png', 'Buy a plane'],
            ['default', 'Car', 'a.png', 'Buy a car'],
            // It has the picture of the train, but its name comes first.
            ['default', 'Boat', 'd.png', 'Buy a boat'],
        ]);

        $this->assertSame([0 => 3, 1 => 2, 2 => 1], TrophyMatcher::pairAlike($child, $parent));
    }

    public function testPairsWithoutAnythingInCommonAreDoubtfulWhenOthersHaveIt(): void
    {
        $child = self::trophies([
            ['default', 'Platinum', 'a.png'],
            ['default', 'Boat', 'b.png'],
            ['default', 'Car', 'c.png'],
            ['default', 'Renamed', 'd.png'],
            ['default', 'Letzter', 'e2.png'],
            ['default', 'Plane', 'f.png'],
            ['default', 'New', 'g.png'],
        ]);
        $parent = self::trophies([
            ['default', 'Platinum', 'a.png'],
            ['default', 'Car', 'c.png'],
            ['default', 'Boat', 'b.png'],
            ['default', 'Old name', 'd.png'],
            ['default', 'Last', 'e.png'],
            ['default', 'Train', 'h.png'],
            ['default', 'Plane', 'f.png'],
        ]);
        $findDoubtful = static fn (array $pairs): array => array_map(
            array_values(...),
            array_map(get_object_vars(...), TrophyMatcher::findDoubtfulPairs($child, $parent, $pairs))
        );

        // The last trophy is new, and stands where the one before it belongs.
        $this->assertSame(
            [[1, 1, 2, 2], [2, 2, 1, 1], [5, 5, 6, null], [6, 6, null, 5]],
            $findDoubtful(range(0, 6))
        );
        // A person has said that the new one is the same as the other.
        $this->assertSame([], $findDoubtful([0 => 0, 1 => 2, 2 => 1, 5 => 6, 6 => 6]));
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3?: string}> $trophies group id, name, picture and text
     * @return list<array<string, string>>
     */
    private static function trophies(array $trophies): array
    {
        return array_map(
            static fn (array $trophy): array => array_combine(
                ['group_id', 'name', 'icon_url', 'detail'],
                $trophy + [3 => '']
            ),
            $trophies
        );
    }
}
