<?php

declare(strict_types=1);

use PSN100\Merge\MergeMethod;

require_once __DIR__ . '/TestCase.php';

/**
 * Which method can connect the new trophies of a version without a person looking at them.
 */
final class MergeMethodTest extends TestCase
{
    public function testFindsTheMethodThatConnectsMostOfTheNewTrophies(): void
    {
        $this->assertSame(MergeMethod::Order, self::findCertain(
            ['Start', 'Boat', 'Car'],
            ['Start', 'Boat', 'Car']
        ));
        $this->assertSame(MergeMethod::Name, self::findCertain(
            ['Start', 'Boat', 'Car'],
            ['Start', 'Boat', 'Plane', 'Car']
        ));
        $this->assertSame(MergeMethod::Icon, self::findCertain(
            ['Start', ['Boot', '', 'boat.png'], ['Auto', '', 'car.png']],
            ['Start', ['Car', '', 'car.png'], ['Boat', '', 'boat.png']]
        ));
        $this->assertSame(null, self::findCertain(['Start', 'Boat'], ['Start']));
    }

    public function testATrophyWithANewNameIsRecognizedByItsText(): void
    {
        $this->assertSame(MergeMethod::Order, self::findCertain(
            ['Start', ['Boat', 'Win a race']],
            ['Start', ['Speedboat', 'Win a race']]
        ));
    }

    public function testATrophyWithTheNameOfAnotherIsOnlyConnectedByItsPlace(): void
    {
        $this->assertSame(null, self::findCertain(['Winner', 'Boat', 'Winner'], ['Winner', 'Winner', 'Car']));
        $this->assertSame(MergeMethod::Order, self::findCertain(['Winner', 'Winner'], ['Winner', 'Winner']));
    }

    public function testTrophiesWithNothingInCommonAreNotConnected(): void
    {
        $this->assertSame(null, self::findCertain(['Start', 'Car'], ['Start', 'Plane']));
        $this->assertSame(null, self::findCertain(
            ['Start', ['', '', '.png']],
            ['Start', ['', '', '.png']]
        ));
    }

    public function testTrophiesThatLookLikeOthersAreNotConnected(): void
    {
        $this->assertSame(MergeMethod::Name, self::findCertain(
            ['Start', ['Boat', 'Win a race'], ['Car', 'Win a race']],
            ['Start', ['Car', 'Win a race'], ['Boat', 'Win a race']]
        ));
    }

    public function testConnectionsThatSomebodyHasMadeAreLeftAlone(): void
    {
        $child = ['Start', 'Boat', 'Car', 'Plane'];
        $parent = ['Start', 'Car', 'Boat', 'Train', 'Plane'];

        // Merging by name would also move the two that are connected by their places.
        $this->assertSame(null, self::findCertain($child, $parent, [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(MergeMethod::Name, self::findCertain($child, $parent, [0 => 0, 1 => 2, 2 => 1]));

        // Merging by order only connects the last one.
        unset($parent[3]);
        $parent = array_values($parent);
        $this->assertSame(MergeMethod::Order, self::findCertain($child, $parent, [0 => 0, 1 => 1, 2 => 2]));
    }

    public function testOneOfTwoTrophiesWithTheSameConnectionCanBeMoved(): void
    {
        $this->assertSame(MergeMethod::Order, self::findCertain(
            ['Start', 'Boat', 'Car'],
            ['Start', 'Boat', 'Car'],
            [0 => 0, 1 => 1, 2 => 1]
        ));
        $this->assertSame(MergeMethod::Name, self::findCertain(
            ['Start', 'Car', 'Boat'],
            ['Start', 'Boat', 'Car'],
            [0 => 0, 1 => 1, 2 => 1]
        ));

        // Nothing tells which one it is.
        $this->assertSame(null, self::findCertain(
            ['Start', 'Boot', 'Auto'],
            ['Start', 'Boat', 'Car'],
            [0 => 0, 1 => 1, 2 => 1]
        ));
    }

    public function testNoTrophyLosesItsConnection(): void
    {
        // Merging by name connects the plane, but nothing else tells that the car isn't a boat then.
        $this->assertSame(MergeMethod::Icon, self::findCertain(
            ['Start', 'Boat', ['Auto', '', 'car.png'], 'Plane'],
            ['Start', 'Boat', ['Car', '', 'car.png'], 'Train', 'Plane'],
            [0 => 0, 1 => 1, 2 => 1]
        ));
    }

    public function testATrophyThatAnotherOneIsConnectedToIsTaken(): void
    {
        $this->assertSame([1 => 0], MergeMethod::Order->connect(
            self::describe(['Boat', 'Car']),
            self::describe(['Train']),
            [1 => 0]
        ));
    }

    /**
     * @param list<string|list<string>> $child names, or names, texts and pictures
     * @param list<string|list<string>> $parent
     * @param array<int, int> $connections
     */
    private static function findCertain(array $child, array $parent, array $connections = [0 => 0]): ?MergeMethod
    {
        return MergeMethod::findCertain(self::describe($child), self::describe($parent), $connections);
    }

    /**
     * @param list<string|list<string>> $trophies
     * @return list<array<string, string>>
     */
    private static function describe(array $trophies): array
    {
        return array_map(
            static fn (string|array $trophy): array => array_combine(
                ['group_id', 'name', 'detail', 'icon_url'],
                ['default', ...(array) $trophy, ...array_slice(['', '', ''], count((array) $trophy))]
            ),
            $trophies
        );
    }
}
