<?php

declare(strict_types=1);

use PSN100\Merge\VersionComparison;
use PSN100\Merge\VersionDifference;

require_once __DIR__ . '/TestCase.php';

/**
 * The merged game's trophies have the ids 1, 2 and so on. Those of the versions are 101, 201 and so on.
 */
final class VersionComparisonTest extends TestCase
{
    public function testFindsNothingWhenEveryVersionHasEveryTrophy(): void
    {
        $comparison = VersionComparison::compare([1, 2], [
            'PS4' => [101 => 1, 102 => 2],
            'PS5' => [201 => 2, 202 => 1],
        ]);

        $this->assertVersions(['PS4' => [[], [], false], 'PS5' => [[], [], false]], $comparison);
        $this->assertSame([], $comparison->unusedTrophies);
        $this->assertSame(null, $comparison->findNewestTrophy());
        $this->assertFalse($comparison->hasNewTrophies());
        $this->assertFalse($comparison->everyVersionHasNewTrophies());
    }

    public function testTellsWhichVersionsDoNotHaveTheNewTrophiesYet(): void
    {
        $comparison = VersionComparison::compare([1], [
            'PS4' => [101 => 1, 102 => null],
            'PS5' => [201 => 1, 202 => null, 203 => null],
            'PSVITA' => [301 => 1],
        ]);

        $this->assertVersions([
            'PS4' => [[102], [], true],
            'PS5' => [[202, 203], [], false],
            'PSVITA' => [[], [], true],
        ], $comparison);
        $this->assertSame(203, $comparison->findNewestTrophy());
        $this->assertTrue($comparison->hasNewTrophies());
        $this->assertFalse($comparison->everyVersionHasNewTrophies());
    }

    public function testTellsWhenEveryVersionHasNewTrophies(): void
    {
        $comparison = VersionComparison::compare([1], [
            'PS4' => [101 => 1, 102 => null],
            'PS5' => [201 => 1, 202 => null],
        ]);

        $this->assertVersions(['PS4' => [[102], [], false], 'PS5' => [[202], [], false]], $comparison);
        $this->assertTrue($comparison->everyVersionHasNewTrophies());
        $this->assertSame([], $comparison->findVersionsToConnect());
    }

    public function testFindsTheVersionsWhoseNewTrophiesTheMergedGameMayHave(): void
    {
        $versions = ['PS4' => [101 => 1, 102 => 2], 'PS5' => [201 => 1, 202 => null], 'PSVITA' => [301 => 1]];

        // Another version has the second one.
        $this->assertSame(['PS5'], VersionComparison::compare([1, 2], $versions)->findVersionsToConnect());

        // No version has the third one.
        unset($versions['PS4']);
        $this->assertSame(['PS5'], VersionComparison::compare([1, 3], $versions)->findVersionsToConnect());
    }

    public function testFindsTheTrophiesThatAnotherVersionHas(): void
    {
        $comparison = VersionComparison::compare([1, 2, 3], [
            'PS4' => [101 => 2, 102 => 1],
            'PS5' => [201 => 1, 202 => 2, 203 => 3],
        ]);

        $this->assertVersions(['PS4' => [[], [3], false], 'PS5' => [[], [], false]], $comparison);
        $this->assertSame([3], $comparison->findTrophies());
        $this->assertSame(3, $comparison->findNewestTrophy());
        $this->assertFalse($comparison->hasNewTrophies());
    }

    public function testListsWithoutTrophiesInCommonAreTheWholeGameTogether(): void
    {
        $base = [101 => 1, 102 => 2];
        $firstAddOn = [301 => 3];
        $everything = [201 => 1, 202 => 2, 203 => 3, 204 => 4];

        $comparison = VersionComparison::compare([1, 2, 3, 4], [
            'base' => $base,
            'PS5' => $everything,
            'first add-on' => $firstAddOn,
            'second add-on' => [401 => 4],
        ]);
        $this->assertSame(null, $comparison->findNewestTrophy());

        // Without the second add-on, neither of the lists that are left has its trophy.
        $comparison = VersionComparison::compare([1, 2, 3, 4], [
            'base' => $base,
            'PS5' => $everything,
            'first add-on' => $firstAddOn,
        ]);
        $this->assertVersions([
            'base' => [[], [4], false],
            'PS5' => [[], [], false],
            'first add-on' => [[], [4], false],
        ], $comparison);
    }

    public function testNewTrophiesInOneOfTheListsAreNewInAllOfThem(): void
    {
        $base = [101 => 1];
        $everything = [201 => 1, 202 => 2, 203 => null];

        $comparison = VersionComparison::compare([1, 2], [
            'base' => $base,
            'PS5' => $everything,
            'add-on' => [301 => 2, 302 => null],
        ]);
        $this->assertVersions([
            'base' => [[], [], false],
            'PS5' => [[203], [], false],
            'add-on' => [[302], [], false],
        ], $comparison);
        $this->assertTrue($comparison->everyVersionHasNewTrophies());

        $comparison = VersionComparison::compare([1, 2], [
            'base' => $base,
            'PS5' => $everything,
            'add-on' => [301 => 2],
        ]);
        $this->assertVersions([
            'base' => [[], [], true],
            'PS5' => [[203], [], false],
            'add-on' => [[], [], true],
        ], $comparison);
    }

    public function testFindsTheTrophiesThatNoVersionHas(): void
    {
        $comparison = VersionComparison::compare([1, 2, 3], ['PS4' => [101 => 1, 102 => 1], 'PS5' => [201 => 1]]);

        $this->assertVersions(['PS4' => [[], [], false], 'PS5' => [[], [], false]], $comparison);
        $this->assertSame([2, 3], $comparison->unusedTrophies);
        $this->assertSame([2, 3], $comparison->findTrophies());
        $this->assertSame(3, $comparison->findNewestTrophy());
    }

    /**
     * @param array<string, array{list<int>, list<int>, bool}> $expected new and missing trophies, and whether new ones
     *     are missing
     */
    private function assertVersions(array $expected, VersionComparison $comparison): void
    {
        $this->assertSame($expected, array_map(
            static fn (VersionDifference $version): array => [
                $version->newTrophies,
                $version->missingTrophies,
                $version->lacksNewTrophies,
            ],
            $comparison->versions
        ));
    }
}
