<?php

declare(strict_types=1);

use PSN100\Catalog\StoredTitle;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\VersionSimilarity;

require_once __DIR__ . '/TestCase.php';

final class VersionSimilarityTest extends TestCase
{
    public function testTheTrophiesDecideHowVersionsCanBeMerged(): void
    {
        $first = ['default', 'First', 'Win a race'];
        $second = ['default', 'Second', 'Win two races'];
        $sameName = ['default', 'First', 'Win two races'];
        $comparisons = [
            'the same' => [[$first, $second], [$first, $second], VersionSimilarity::SameOrder, MergeMethod::Order],
            'other letters' => [
                [$first, ['default', "SECOND\t", ' Win Two Races']],
                [$first, $second],
                VersionSimilarity::SameOrder,
                MergeMethod::Order,
            ],
            'the same names in the same order' => [
                [$first, $sameName],
                [$first, $sameName],
                VersionSimilarity::SameOrder,
                MergeMethod::Order,
            ],
            'another order' => [[$second, $first], [$first, $second], VersionSimilarity::OtherOrder, MergeMethod::Name],
            'another group' => [
                [$first, ['001', 'Second', 'Win two races']],
                [$first, $second],
                VersionSimilarity::OtherOrder,
                MergeMethod::Name,
            ],
            'the same names in another order' => [
                [$sameName, $first],
                [$first, $sameName],
                VersionSimilarity::OtherOrder,
                MergeMethod::Name,
            ],
            'the same trophy twice in another order' => [
                [$first, $first, $second],
                [$second, $first, $first],
                VersionSimilarity::Ambiguous,
                null,
            ],
            'another text' => [[$first], [$sameName], VersionSimilarity::Different, null],
            'fewer trophies' => [[$first], [$first, $second], VersionSimilarity::Different, null],
            'the same trophy twice' => [[$first, $first], [$first, $second], VersionSimilarity::Different, null],
            'no trophies' => [[], [], VersionSimilarity::Different, null],
        ];

        foreach ($comparisons as $case => [$left, $right, $similarity, $method]) {
            $actual = VersionSimilarity::compare(self::title($left), self::title($right));

            $this->assertSame([$case, $similarity], [$case, $actual]);
            $this->assertSame([$case, $method], [$case, $actual->mergeMethod()]);
        }
    }

    /**
     * @param list<array{string, string, string}> $trophies group id, name and detail
     */
    private static function title(array $trophies): StoredTitle
    {
        return new StoredTitle('NPWR00001_00', trophies: array_map(
            static fn (array $trophy): array => array_combine(['group_id', 'name', 'detail'], $trophy),
            $trophies
        ));
    }
}
